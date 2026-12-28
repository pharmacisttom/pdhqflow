<?php

namespace App\Http\Controllers;

use App\Services\PatientVerification;
use App\Services\QueueEngine;
use App\Services\ReceptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QueueController extends Controller
{
    public function __construct(
        private QueueEngine $queue,
        private ReceptionService $reception,
        private PatientVerification $patients,
    ) {}

    private function authorizeQueue(?string $point = null, bool $admin = false)
    {
        abort_unless(session('actor') && in_array(session('role'), $admin ? ['admin'] : ['admin', 'operator'], true), 403);
        if ($point !== null && session('point') !== null) {
            abort_unless(session('point') === $point, 403);
        }
        request()->attributes->set('queue_uuid', (string) Str::uuid());
    }

    public function board(Request $request)
    {
        $this->authorizeQueue();
        $request->validate(['date' => 'sometimes|date_format:Y-m-d']);
        $date = $request->date ?: $this->queue->now()->toDateString();
        $points = DB::table('service_points')->orderBy('code')->get();
        $slots = DB::table('service_slots')->where('date', $date)->orderBy('start')->get();
        $tickets = $this->queue->query()->join('patient_journeys as j', 't.journey', '=', 'j.id')
            ->addSelect('j.hn', 'j.name', 'j.revoked')->where('t.date', $date)
            ->when(session('point') !== null, fn ($q) => $q->where('t.point', session('point')))
            ->orderBy('t.id')->get();
        $wait = [];
        foreach ($tickets as $ticket) {
            $ticket->name = Crypt::decryptString($ticket->name);
            $ticket->hn = Crypt::decryptString($ticket->hn);
            if ($ticket->checked_in_at && $ticket->started_at) {
                $wait[] = (strtotime($ticket->started_at) - strtotime($ticket->checked_in_at)) / 60;
            }
        }
        sort($wait);
        $n = count($wait);
        $stats = [
            'total' => $tickets->count(), 'waiting' => $tickets->where('state', 'WAITING')->count(),
            'serving' => $tickets->where('state', 'IN_SERVICE')->count(), 'completed' => $tickets->where('state', 'COMPLETED')->count(),
            'booked' => $tickets->where('state', 'BOOKED')->count(),
            'mean' => $n ? round(array_sum($wait) / $n, 1) : null, 'median' => $n ? round(collect($wait)->median(), 1) : null,
            'p90' => $n ? round($wait[(int) ceil($n * .9) - 1], 1) : null,
        ];

        return response()->json(compact('points', 'slots', 'tickets', 'stats'))->header('Cache-Control', 'private, no-store');
    }

    /** Open slots with capacity left for the booking calendar. */
    public function slots(Request $request)
    {
        $this->authorizeQueue();
        $v = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'point' => 'sometimes|nullable|string|max:12',
        ]);
        $max = $this->queue->now()->addDays((int) config('himpro.booking_days', 90))->toDateString();
        abort_if($v['date'] > $max, 422, 'จองล่วงหน้าได้ไม่เกิน '.(int) config('himpro.booking_days', 90).' วัน');
        $slots = $this->queue->availableSlots($v['date'], $v['point'] ?? null)->map(function ($s) {
            $s->remaining = $s->capacity - $s->reserved - $s->used;

            return $s;
        })->values();

        return response()->json(['date' => $v['date'], 'slots' => $slots], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function display()
    {
        abort_unless(session('actor') && in_array(session('role'), ['admin', 'operator', 'tv'], true), 403);
        $assignedPoint = session('point');
        $points = DB::table('service_points')->where('open', true)
            ->when($assignedPoint !== null, fn ($q) => $q->where('code', $assignedPoint))
            ->get(['code', 'name', 'room']);
        $calls = $this->queue->query()->where('t.date', $this->queue->now()->toDateString())
            ->whereIn('t.state', ['CALLED', 'IN_SERVICE'])->where('p.open', true)
            ->when($assignedPoint !== null, fn ($q) => $q->where('t.point', $assignedPoint))
            ->orderByDesc('t.called_at')->orderByDesc('t.id')
            ->select('t.number', 't.point', 'p.room', 't.state', 't.his_queue', 't.his_oqueue_status')->get();

        return compact('points', 'calls');
    }

    public function history()
    {
        $this->authorizeQueue(null, true);

        return DB::table('queue_events')->when(session('point') !== null, fn ($q) => $q->where('point', session('point')))
            ->orderByDesc('id')->paginate(50, ['ticket', 'actor', 'point', 'action', 'previous', 'state', 'version', 'correlation', 'created_at']);
    }

    public function reports(Request $request)
    {
        $this->authorizeQueue();
        $v = $request->validate([
            'from' => 'sometimes|date_format:Y-m-d',
            'to' => 'sometimes|date_format:Y-m-d',
            'point' => 'sometimes|nullable|string|max:12',
        ]);
        $today = $this->queue->now()->toDateString();
        $from = $v['from'] ?? $this->queue->now()->subDays(6)->toDateString();
        $to = $v['to'] ?? $today;
        abort_if($from > $to, 422, 'ช่วงวันที่ไม่ถูกต้อง');
        $pointFilter = session('point') ?? ($v['point'] ?? null);

        $points = DB::table('service_points')->orderBy('code')
            ->when($pointFilter !== null, fn ($q) => $q->where('code', $pointFilter))
            ->get(['code', 'name']);

        $tickets = DB::table('queue_tickets')
            ->whereBetween('date', [$from, $to])
            ->when($pointFilter !== null, fn ($q) => $q->where('point', $pointFilter))
            ->get(['point', 'date', 'state', 'checked_in_at', 'started_at']);

        $calcWait = function ($group) {
            $wait = [];
            foreach ($group as $t) {
                if ($t->checked_in_at && $t->started_at) {
                    $diff = (strtotime($t->started_at) - strtotime($t->checked_in_at)) / 60;
                    if ($diff >= 0) {
                        $wait[] = $diff;
                    }
                }
            }
            sort($wait);
            $n = count($wait);

            return [
                'mean' => $n ? round(array_sum($wait) / $n, 1) : null,
                'p90' => $n ? round($wait[(int) ceil($n * .9) - 1], 1) : null,
            ];
        };

        $overallWait = $calcWait($tickets);
        $summary = [
            'total' => $tickets->count(),
            'completed' => $tickets->where('state', 'COMPLETED')->count(),
            'waiting' => $tickets->where('state', 'WAITING')->count(),
            'serving' => $tickets->where('state', 'IN_SERVICE')->count(),
            'no_show' => $tickets->where('state', 'NO_SHOW')->count(),
            'cancelled' => $tickets->where('state', 'CANCELLED')->count(),
            'transferred' => $tickets->where('state', 'TRANSFERRED')->count(),
            'mean_wait_min' => $overallWait['mean'],
            'p90_wait_min' => $overallWait['p90'],
        ];

        $byPoint = $points->map(function ($p) use ($tickets, $calcWait) {
            $g = $tickets->where('point', $p->code);
            $w = $calcWait($g);

            return [
                'code' => $p->code,
                'name' => $p->name,
                'total' => $g->count(),
                'completed' => $g->where('state', 'COMPLETED')->count(),
                'no_show' => $g->where('state', 'NO_SHOW')->count(),
                'cancelled' => $g->where('state', 'CANCELLED')->count(),
                'transferred' => $g->where('state', 'TRANSFERRED')->count(),
                'mean_wait_min' => $w['mean'],
            ];
        })->values();

        $byDate = $tickets->groupBy('date')->sortKeys()->map(fn ($g, $d) => [
            'date' => $d,
            'total' => $g->count(),
            'completed' => $g->where('state', 'COMPLETED')->count(),
            'no_show' => $g->where('state', 'NO_SHOW')->count(),
            'cancelled' => $g->where('state', 'CANCELLED')->count(),
        ])->values();

        $reviews = session('role') === 'admin'
            ? DB::table('reviews')->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status')
            : null;

        return response()->json(compact('from', 'to', 'summary', 'byPoint', 'byDate', 'reviews'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function point(Request $request)
    {
        $v = $request->validate([
            'code' => 'required|regex:/^[A-Z][A-Z0-9]{0,11}$/', 'name' => 'required|string|max:150',
            'room' => 'required|string|max:100', 'open' => 'required|boolean', 'prefix' => 'sometimes|regex:/^[A-Z][A-Z0-9]{0,11}$/',
            'english' => 'nullable|string|max:150', 'building' => 'nullable|string|max:120',
            'floor' => 'nullable|string|max:50', 'description' => 'nullable|string|max:250',
            'roomcode' => 'nullable|string|max:20', 'clinic' => 'nullable|string|max:20', 'send_scr_room' => 'nullable|string|max:20',
            'public_board' => 'sometimes|boolean',
        ]);
        $this->authorizeQueue($v['code'], true);

        return $this->queue->write(function () use ($v) {
            $point = DB::table('service_points')->where('code', $v['code']);
            $old = $point->first();
            $v['prefix'] = $v['prefix'] ?? $old?->prefix ?? $v['code'];
            abort_if($old && $v['prefix'] !== $old->prefix, 409, 'ไม่สามารถเปลี่ยนคำนำหน้าคิว');
            abort_if(DB::table('service_points')->where('prefix', $v['prefix'])->where('code', '<>', $v['code'])->exists(), 409, 'คำนำหน้าคิวซ้ำ');
            $v['version'] = ($old?->version ?? 0) + 1;
            DB::table('service_points')->updateOrInsert(['code' => $v['code']], $v);
            $this->queue->audit($v['open'] ? 'open-point' : 'close-point', $v['code']);

            return response()->json($point->first());
        });
    }

    public function slot(Request $request)
    {
        $v = $request->validate([
            'point' => 'required|string|max:12', 'date' => 'required|date_format:Y-m-d',
            'start' => 'required|date_format:H:i', 'end' => ['required', 'regex:/^(?:(?:[01][0-9]|2[0-3]):[0-5][0-9]|24:00)$/D'],
            'capacity' => 'required|integer|min:1|max:10000', 'reserved' => 'sometimes|integer|min:0|lte:capacity', 'open' => 'required|boolean',
        ]);
        $this->authorizeQueue($v['point'], true);
        abort_unless($v['end'] > $v['start'], 422, 'เวลาไม่ถูกต้อง');

        return $this->queue->write(function () use ($v) {
            abort_unless(DB::table('service_points')->where('code', $v['point'])->exists(), 404);
            $key = array_intersect_key($v, array_flip(['point', 'date', 'start']));
            $slot = DB::table('service_slots')->where($key);
            $old = $slot->first();
            $v['reserved'] = $v['reserved'] ?? $old?->reserved ?? 0;
            abort_if(($old?->used ?? 0) + $v['reserved'] > $v['capacity'], 409, 'จำนวนคิวเกินความจุ');
            abort_if($old?->used && $old->end !== $v['end'], 409, 'รอบนี้มีการจองแล้ว');
            abort_if(DB::table('service_slots')->where('point', $v['point'])->where('date', $v['date'])
                ->where('start', '<>', $v['start'])->where('start', '<', $v['end'])->where('end', '>', $v['start'])->exists(), 409, 'เวลาซ้อนกับรอบเดิม');
            $v['version'] = ($old?->version ?? 0) + 1;
            DB::table('service_slots')->updateOrInsert($key, $v);
            $this->queue->audit($v['open'] ? 'open-slot' : 'close-slot', $v['point']);

            return response()->json($slot->first());
        });
    }

    /** Bulk-open recurring slots for a date range (weekday mask 1=Mon … 7=Sun). */
    public function slotsBulk(Request $request)
    {
        $v = $request->validate([
            'point' => 'required|string|max:12',
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'start' => 'required|date_format:H:i',
            'end' => ['required', 'regex:/^(?:(?:[01][0-9]|2[0-3]):[0-5][0-9]|24:00)$/D'],
            'capacity' => 'required|integer|min:1|max:10000',
            'days' => 'required|array|min:1',
            'days.*' => 'integer|between:1,7',
            'open' => 'sometimes|boolean',
        ]);
        $this->authorizeQueue($v['point'], true);
        abort_unless($v['end'] > $v['start'], 422, 'เวลาไม่ถูกต้อง');
        abort_unless(DB::table('service_points')->where('code', $v['point'])->exists(), 404, 'ไม่พบจุดบริการ');
        $today = $this->queue->now()->toDateString();
        abort_if($v['from'] < $today, 422, 'ไม่สามารถสร้างรอบเวลาย้อนหลังได้');
        $max = $this->queue->now()->addDays(365)->toDateString();
        abort_if($v['to'] > $max, 422, 'สร้างรอบเวลาล่วงหน้าได้ไม่เกิน 365 วัน');
        $weekdays = array_map('intval', $v['days']);

        return $this->queue->write(function () use ($v, $weekdays) {
            $created = 0;
            $skipped = 0;
            $cursor = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $v['from'], 'Asia/Bangkok')->startOfDay();
            $end = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $v['to'], 'Asia/Bangkok')->startOfDay();
            for (; $cursor->lte($end); $cursor->addDay()) {
                if (! in_array($cursor->dayOfWeekIso, $weekdays, true)) {
                    continue;
                }
                $date = $cursor->toDateString();
                $overlap = DB::table('service_slots')->where('point', $v['point'])->where('date', $date)
                    ->where('start', '<', $v['end'])->where('end', '>', $v['start'])->exists();
                if ($overlap) {
                    $skipped++;

                    continue;
                }
                DB::table('service_slots')->insert([
                    'point' => $v['point'], 'date' => $date, 'start' => $v['start'], 'end' => $v['end'],
                    'capacity' => $v['capacity'], 'reserved' => 0, 'used' => 0, 'open' => (bool) ($v['open'] ?? true),
                ]);
                $created++;
            }
            $this->queue->audit('bulk-slots', $v['point']);

            return response()->json(['created' => $created, 'skipped' => $skipped]);
        });
    }

    /**
     * Book a slot. The patient must exist in HIMPRO 251 (or the synthetic lab
     * directory) and staff must confirm one pt.ptclass row. No HIS write happens
     * here: only 240 qflow journey/ticket/QR for the chosen date.
     */
    public function issue(Request $request)
    {
        $today = $this->queue->now()->toDateString();
        $maxDate = $this->queue->now()->addDays((int) config('himpro.booking_days', 90))->toDateString();
        $v = $request->validate([
            'hn' => ['required', 'string', 'regex:/^[A-Z0-9-]{1,30}$/'],
            'point' => 'required|string|max:12',
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today, 'before_or_equal:'.$maxDate],
            'slot_id' => 'nullable|integer|min:1',
            'listno' => 'required|integer|min:1',
            'verified' => 'accepted',
            'priority' => 'sometimes|boolean',
            'reason' => 'nullable|required_if:priority,true,1|string|max:250',
        ]);
        $this->authorizeQueue($v['point'], (bool) ($v['priority'] ?? false));

        $date = $v['date'] ?? $today;
        $check = $this->patients->forBooking(trim($v['hn']), (int) $v['listno'], $date);
        $patient = $check['patient'];
        $class = $check['class'];

        return $this->queue->write(function () use ($v, $date, $patient, $class, $check) {
            $row = $this->queue->issue([
                'hn' => $patient['hn'], 'name' => $patient['fullname'], 'point' => $v['point'], 'date' => $date,
                'slot_id' => $v['slot_id'] ?? null, 'priority' => (bool) ($v['priority'] ?? false), 'reason' => $v['reason'] ?? null,
            ]);
            DB::table('queue_tickets')->where('id', $row->id)->update([
                'class_listno' => (int) $class['listno'], 'class_code' => $class['ptclass'],
            ]);
            DB::table('arrivals')->insert([
                'journey' => $row->journey, 'actor' => session('actor'), 'created_at' => now(),
                'visit_key' => hash('sha256', $row->journey),
                'details' => encrypt([
                    'source' => $check['source'],
                    'patient' => [
                        'hn' => $patient['hn'], 'fullname' => $patient['fullname'], 'dob' => $patient['dob'] ?? null,
                        'sex' => $patient['sex'] ?? null, 'phone' => $patient['phone'] ?? null, 'address' => $patient['address'] ?? null,
                    ],
                    'class' => [
                        'listno' => (int) $class['listno'], 'ptclass' => $class['ptclass'],
                        'classNo' => $class['classNo'] ?? null, 'startdate' => $class['startdate'] ?? null,
                        'expire' => $class['expire'] ?? null, 'mainhos' => $class['mainhos'] ?? null, 'subhos' => $class['subhos'] ?? null,
                    ],
                    'verified_by' => session('actor'), 'verified_at' => $this->queue->now()->toIso8601String(),
                ]),
            ]);

            return response()->json($this->queue->ticket($row->id));
        });
    }

    /** Search today's not-yet-received bookings by QR token, queue number, HN or name. */
    public function arrivalLookup(Request $request)
    {
        $q = trim((string) $request->validate(['q' => 'required|string|max:600'])['q']);
        $token = null;
        if (preg_match('~#?/?journey/([A-Za-z0-9]+)~', $q, $m)) {
            $token = $m[1];
            $q = '';
        } elseif (preg_match('/^[a-f0-9]{64}$/Di', $q)) {
            $token = $q;
            $q = '';
        }
        $today = $this->queue->now()->toDateString();
        $rows = $this->queue->query()->join('patient_journeys as j', 't.journey', '=', 'j.id')
            ->addSelect('j.hn', 'j.name', 'j.hash')
            ->where('t.date', $today)->whereIn('t.state', QueueEngine::RECEIVABLE)
            ->when(session('point') !== null, fn ($w) => $w->where('t.point', session('point')))
            ->orderBy('t.id')->get();
        foreach ($rows as $ticket) {
            $ticket->hn = Crypt::decryptString($ticket->hn);
            $ticket->name = Crypt::decryptString($ticket->name);
        }
        $needle = mb_strtolower($q);
        $matches = $rows->filter(function ($ticket) use ($token, $needle) {
            if ($token !== null) {
                return hash_equals($ticket->hash, hash('sha256', $token));
            }
            if ($needle === '') {
                return false;
            }

            return str_contains(mb_strtolower($ticket->number), $needle)
                || str_contains(mb_strtolower($ticket->hn), $needle)
                || str_contains(mb_strtolower($ticket->name), $needle);
        })->values();
        foreach ($matches as $ticket) {
            unset($ticket->hash);
        }

        return response()->json(['via' => $token !== null ? 'qr' : 'search', 'matches' => $matches])
            ->header('Cache-Control', 'private, no-store');
    }

    /** Fresh HIMPRO 251 comparison for one ticket (read-only). */
    public function patient(Request $request, int $id)
    {
        $row = $this->queue->ticket($id);
        $this->authorizeQueue($row->point);
        $listno = $request->integer('listno');
        $data = $this->reception->inspect($id, $listno > 0 ? $listno : null);

        return response()->json($data + ['ticket' => $row])->header('Cache-Control', 'private, no-store');
    }

    /** "รับเข้าคิว": 251 re-check → gated 254 write → WAITING. */
    public function receive(Request $request, int $id)
    {
        $v = $request->validate([
            'version' => 'required|integer|min:1', 'listno' => 'required|integer|min:1', 'reason' => 'nullable|string|max:250',
        ]);
        $row = $this->queue->ticket($id);
        $this->authorizeQueue($row->point);
        $ticket = $this->reception->receive($id, (int) $v['version'], (int) $v['listno'], $v['reason'] ?? null);

        return response()->json($ticket)->header('Cache-Control', 'private, no-store');
    }

    /**
     * Public QR tracking (no staff session). The random token is the secret; the
     * response contains queue status only — never HN, name, phone or address.
     */
    public function track(string $token)
    {
        $journey = DB::table('patient_journeys')->where('hash', hash('sha256', $token))->first();
        abort_unless($journey, 404, 'ไม่พบลิงก์ติดตามคิว');
        abort_if($journey->revoked || $journey->expires <= $this->queue->now()->timestamp, 404, 'ลิงก์นี้หมดอายุหรือถูกยกเลิก กรุณาติดต่อเจ้าหน้าที่');
        // The QR is single-day: only the booked service date (00:00–23:59) works.
        abort_unless($journey->date === $this->queue->now()->toDateString(), 404, 'ลิงก์นี้ใช้ได้เฉพาะวันนัด');
        $steps = $this->queue->query()->where('t.journey', $journey->id)->orderBy('t.step')->get();
        abort_unless($steps->isNotEmpty(), 404, 'ไม่พบคิว');
        $ticket = $steps->last();
        $ahead = $ticket->state === 'WAITING'
            ? $this->queue->waiting($ticket->point, $ticket->date)->pluck('t.id')->search($ticket->id)
            : null;
        $called = DB::table('queue_tickets')->where('date', $ticket->date)->where('point', $ticket->point)->where('state', 'CALLED')
            ->orderByDesc('called_at')->orderByDesc('id')->value('number');

        return response()->json([
            'number' => $ticket->number,
            'state' => $ticket->state,
            'point' => $ticket->location,
            'room' => $ticket->room,
            'building' => $ticket->building,
            'floor' => $ticket->floor,
            'start' => $ticket->start,
            'end' => $ticket->end,
            'date' => $ticket->date,
            'ahead' => $ahead === false ? null : $ahead,
            'called' => $called,
            'his_queue' => $ticket->his_queue,
            'his_status' => $ticket->his_status,
            'his_oqueue_status' => $ticket->his_oqueue_status,
            'expires' => (int) $journey->expires,
            'updated' => $this->queue->now()->timestamp,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function next(Request $request)
    {
        $point = $request->validate(['point' => 'required|string|max:12'])['point'];
        $this->authorizeQueue($point);

        return $this->queue->write(function () use ($point) {
            $row = $this->queue->waiting($point, $this->queue->now()->toDateString())->first();
            abort_unless($row, 409, 'ไม่มีคิวพร้อมเรียก');

            return response()->json($this->queue->change($row, 'call', []));
        });
    }

    public function action(Request $request, int $id, string $action)
    {
        $reason = in_array($action, ['transfer', 'parallel', 'skip', 'cancel', 'hold', 'absent', 'replace', 'revoke', 'priority'], true) ? 'required' : 'nullable';
        $v = $request->validate([
            'version' => 'required|integer|min:1', 'reason' => $reason.'|string|max:250',
            'point' => (in_array($action, ['transfer', 'parallel'], true) ? 'required' : 'nullable').'|string|max:12',
        ]);

        return $this->queue->write(function () use ($id, $action, $v) {
            $row = $this->queue->ticket($id);
            $this->authorizeQueue($row->point, in_array($action, ['revoke', 'replace', 'priority'], true));
            abort_unless((int) $v['version'] === $row->version, 409, 'ข้อมูลเปลี่ยนแปลง กรุณาโหลดใหม่');
            if (in_array($action, ['print', 'revoke', 'replace'], true)) {
                return response()->json($this->queue->document($row, $action, $v['reason'] ?? null))->header('Cache-Control', 'private, no-store');
            }
            if ($action === 'parallel') {
                return response()->json($this->queue->parallel($row, $v));
            }
            abort_if($action === 'checkin', 410, 'ระบบเปลี่ยนเป็น "รับเข้าคิว" ซึ่งตรวจ HIMPRO และบันทึก visit แล้ว กรุณากดรับเข้าคิว');

            return response()->json($this->queue->change($row, $action, $v));
        });
    }
}
