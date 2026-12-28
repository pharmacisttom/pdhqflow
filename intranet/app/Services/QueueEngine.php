<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QueueEngine
{
    public const TERMINAL = ['COMPLETED', 'NO_SHOW', 'CANCELLED', 'TRANSFERRED'];

    /** States from which staff may press "รับเข้าคิว". */
    public const RECEIVABLE = ['BOOKED', 'ISSUED', 'WAITING_FOR_SLOT'];

    public const TRANSITIONS = [
        'call' => [['WAITING'], 'CALLED'],
        'recall' => [['CALLED'], 'CALLED'],
        'start' => [['CALLED'], 'IN_SERVICE'],
        'hold' => [['WAITING', 'CALLED'], 'ON_HOLD'],
        'skip' => [['WAITING', 'CALLED'], 'SKIPPED'],
        'restore' => [['SKIPPED', 'ON_HOLD'], 'WAITING'],
        'priority' => [['WAITING'], 'WAITING'],
        'complete' => [['IN_SERVICE'], 'COMPLETED'],
        'transfer' => [['IN_SERVICE'], 'TRANSFERRED'],
        'absent' => [['BOOKED', 'ISSUED', 'WAITING_FOR_SLOT', 'SKIPPED', 'CALLED'], 'NO_SHOW'],
        'cancel' => [['BOOKED', 'ISSUED', 'WAITING_FOR_SLOT', 'WAITING', 'CALLED', 'SKIPPED', 'ON_HOLD'], 'CANCELLED'],
    ];

    public function now()
    {
        return now('Asia/Bangkok');
    }

    public function write(callable $fn)
    {
        // Serialize writers before any queue read, including across a transfer.
        // Updating the sentinel also acquires SQLite's write lock in local tests.
        return DB::transaction(function () use ($fn) {
            abort_unless(DB::table('queue_sequences')->where('key', 'writer')->increment('value'), 503);

            return $fn();
        }, 5);
    }

    public function audit(string $action, string $point, ?object $row = null, ?string $before = null, ?string $reason = null)
    {
        DB::table('queue_events')->insert([
            'ticket' => $row?->id, 'action' => $action, 'point' => $point, 'actor' => session('actor') ?: 'demo-seeder',
            'previous' => $before, 'state' => $row?->state, 'version' => in_array($action, ['print-request', 'parallel'], true) ? null : $row?->version, 'correlation' => request()->attributes->get('queue_uuid') ?? (string) Str::uuid(),
            'reason' => $reason ? Crypt::encryptString($reason) : null, 'created_at' => $this->now(),
        ]);
    }

    public function query()
    {
        return DB::table('queue_tickets as t')->join('service_points as p', 't.point', '=', 'p.code')
            ->leftJoin('service_slots as s', 's.id', '=', 't.slot')
            ->select('t.*', 's.start', 's.end', 'p.room', 'p.name as location', 'p.building', 'p.floor');
    }

    public function ticket(int $id)
    {
        return $this->query()->where('t.id', $id)->firstOrFail();
    }

    public function waiting(string $point, string $date)
    {
        return $this->query()->where('t.date', $date)->where('t.point', $point)->where('t.state', 'WAITING')
            ->orderByDesc('t.priority')->orderBy('t.checked_in_at')->orderBy('t.id');
    }

    /** The QR is valid only on the booked service day (until 23:59:59 Asia/Bangkok). */
    public function expiresFor(string $date): int
    {
        return Carbon::createFromFormat('Y-m-d', $date, 'Asia/Bangkok')->endOfDay()->timestamp;
    }

    /** Slot left for booking: open, covers the date, still ahead for today, and has capacity. */
    public function availableSlots(string $date, ?string $point = null)
    {
        $today = $this->now()->toDateString();
        $time = $this->now()->format('H:i');
        abort_if($date < $today, 422, 'ไม่สามารถจองย้อนหลังได้');

        return DB::table('service_slots')->where('date', $date)->where('open', true)
            ->when($point, fn ($q) => $q->where('point', $point))
            ->when($date === $today, fn ($q) => $q->where('end', '>', $time))
            ->whereRaw('used + reserved < capacity')
            ->orderBy('point')->orderBy('start')->get();
    }

    /**
     * Book a queue ticket for a chosen date/slot. This only writes to 240 qflow
     * (journey + ticket + QR); HIMPRO is untouched until staff press รับเข้าคิว.
     */
    public function issue(array $data, ?object $previous = null, ?int $step = null)
    {
        $now = $this->now();
        $today = $now->toDateString();
        $time = $now->format('H:i');
        $date = $previous?->date ?? ($data['date'] ?? $today);
        $point = DB::table('service_points')->where('code', $data['point'])->where('open', true)->lockForUpdate()->first();
        abort_unless($point, 409, 'จุดบริการปิดหรือไม่พบจุดบริการ');
        $priority = (bool) ($previous?->priority ?? $data['priority'] ?? false);
        $slot = null;
        if (! $priority) {
            $slot = $this->pickSlot($point->code, $date, $today, $time, $data['slot_id'] ?? null);
            DB::table('service_slots')->where('id', $slot->id)->increment('used');
        }
        if (! $previous) {
            // One active journey per HN per service date; different dates are allowed.
            $key = hash_hmac('sha256', strtoupper($data['hn']).'|'.$date, config('app.key'));
            abort_if(DB::table('patient_journeys')->where('active_key', $key)->exists(), 409, 'มีนัดที่ยังไม่สิ้นสุดในวันนี้แล้ว');
            $token = bin2hex(random_bytes(32));
            $journey = (string) Str::uuid();
            DB::table('patient_journeys')->insert([
                'id' => $journey, 'date' => $date, 'hn' => Crypt::encryptString($data['hn']), 'name' => Crypt::encryptString($data['name']),
                'active_key' => $key, 'hash' => hash('sha256', $token), 'token' => Crypt::encryptString($token),
                'expires' => $this->expiresFor($date), 'created_at' => $now,
            ]);
        } else {
            $journey = $previous->journey;
        }
        $key = $date.':'.$point->prefix;
        $next = (int) DB::table('queue_sequences')->where('key', $key)->value('value') + 1;
        DB::table('queue_sequences')->updateOrInsert(['key' => $key], ['value' => $next]);
        $nextStep = $step ?? ((int) DB::table('queue_tickets')->where('journey', $journey)->max('step') + 1);
        $id = DB::table('queue_tickets')->insertGetId([
            'journey' => $journey, 'date' => $date, 'point' => $point->code, 'slot' => $slot?->id, 'priority' => $priority,
            'number' => sprintf('%s-%03d', $point->prefix, $next), 'step' => $nextStep,
            'state' => $this->initialState($date, $today, $slot, $time), 'created_at' => $now,
        ]);
        $row = $this->ticket($id);
        $this->audit('issue', $point->code, $row, null, $data['reason'] ?? null);
        $this->publish($row, $previous ? ($step !== null ? 'QUEUE_TICKET_ISSUED' : 'QUEUE_TRANSFERRED') : 'QUEUE_TICKET_ISSUED');

        return $row;
    }

    private function initialState(string $date, string $today, ?object $slot, string $time): string
    {
        if ($date > $today) {
            return 'BOOKED';
        }
        if ($slot && $slot->start > $time) {
            return 'WAITING_FOR_SLOT';
        }

        return 'ISSUED';
    }

    private function pickSlot(string $point, string $date, string $today, string $time, $slotId = null): object
    {
        if ($slotId !== null) {
            $slot = DB::table('service_slots')->where('id', (int) $slotId)->where('point', $point)->where('date', $date)
                ->where('open', true)->lockForUpdate()->first();
            abort_unless($slot, 409, 'ไม่พบรอบเวลาที่เลือก กรุณาเลือกรอบอื่น');
            abort_if($date === $today && $slot->end <= $time, 409, 'รอบเวลานี้ผ่านไปแล้ว กรุณาเลือกรอบอื่น');
            abort_if($slot->used + $slot->reserved >= $slot->capacity, 409, 'รอบเวลานี้เต็มแล้ว กรุณาเลือกรอบอื่น');

            return $slot;
        }
        $slot = DB::table('service_slots')->where('point', $point)->where('date', $date)
            ->where('open', true)->when($date === $today, fn ($q) => $q->where('end', '>', $time))
            ->whereRaw('used + reserved < capacity')->orderBy('start')->lockForUpdate()->first();
        abort_unless($slot, 409, $date === $today ? 'ไม่มีรอบว่างวันนี้ กรุณาเลือกวันนัดถัดไป' : 'ไม่มีรอบว่างในวันที่เลือก กรุณาเลือกวันอื่น');

        return $slot;
    }

    public function parallel(object $row, array $data)
    {
        abort_if(in_array($row->state, self::TERMINAL, true), 409, 'ไม่สามารถเพิ่มขั้นตอนขนานจากคิวที่สิ้นสุดแล้ว');
        abort_if($row->date !== $this->now()->toDateString(), 409, 'คิวหมดวันให้บริการ');
        abort_if(
            DB::table('queue_tickets')->where('journey', $row->journey)->where('point', $data['point'])
                ->whereNotIn('state', self::TERMINAL)->exists(),
            409,
            'ผู้ป่วยมีคิวที่จุดบริการนี้แล้ว'
        );
        abort_if(in_array($row->state, self::RECEIVABLE, true), 409, 'ต้องรับเข้าคิวก่อนเพิ่มขั้นตอนขนาน');
        $maxStep = (int) DB::table('queue_tickets')->where('journey', $row->journey)->max('step');
        $this->audit('parallel', $row->point, $row, $row->state, $data['reason'] ?? null);

        return $this->issue($data, $row, $maxStep + 1);
    }

    public function change(object $row, string $action, array $data)
    {
        abort_unless(isset(self::TRANSITIONS[$action]), 404);
        [$allowed,$state] = self::TRANSITIONS[$action];
        abort_unless(in_array($row->state, $allowed, true), 409, 'ไม่สามารถทำรายการในสถานะนี้ได้');
        $now = $this->now();
        abort_if($row->date !== $now->toDateString() && ! in_array($action, ['cancel', 'absent', 'complete'], true), 409, 'คิวหมดวันให้บริการ');
        $set = ['state' => $state, 'version' => $row->version + 1];
        if ($action === 'priority') {
            $set['priority'] = true;
        }
        $field = match ($action) {
            'call','recall' => 'called_at','start' => 'started_at',
            'transfer','complete','absent','cancel' => 'completed_at', default => null
        };
        if ($field) {
            $set[$field] = $now;
        }
        DB::table('queue_tickets')->where('id', $row->id)->update($set);
        if ($action === 'cancel' && $row->slot && ! $row->checked_in_at) {
            DB::table('service_slots')->where('id', $row->slot)->decrement('used');
        }
        if (in_array($action, ['complete', 'absent', 'cancel'], true)) {
            $hasOpen = DB::table('queue_tickets')->where('journey', $row->journey)
                ->whereNotIn('state', self::TERMINAL)->exists();
            if (! $hasOpen) {
                DB::table('patient_journeys')->where('id', $row->journey)->update(['active_key' => null, 'completed_at' => $now]);
            }
        }
        $new = $this->ticket($row->id);
        $this->audit($action, $row->point, $new, $row->state, $data['reason'] ?? null);
        $result = $action === 'transfer' ? $this->issue($data, $row) : $new;
        if ($action !== 'transfer') {
            $this->publish($new, match ($action) {
                'call','recall' => 'QUEUE_CALLED','skip' => 'QUEUE_SKIPPED','complete' => 'QUEUE_COMPLETED',
                'cancel' => 'QUEUE_CANCELLED',default => 'QUEUE_STATUS_UPDATED'
            });
        }
        // Changes affect counts and current calls for other patients at this point.
        foreach ($this->query()->where('t.date', $row->date)->where('t.point', $row->point)
            ->where('t.id', '<>', $result->id)->whereNotIn('t.state', self::TERMINAL)->get() as $peer) {
            $this->publish($peer, 'QUEUE_SNAPSHOT_UPDATED');
        }

        return $result;
    }

    /**
     * "รับเข้าคิว": BOOKED / ISSUED / WAITING_FOR_SLOT -> WAITING.
     * ReceptionService calls this only after the optional HIMPRO 254 write.
     */
    public function receive(object $row, array $data): object
    {
        return $this->write(function () use ($row, $data) {
            $fresh = $this->ticket($row->id);
            abort_unless(in_array($fresh->state, self::RECEIVABLE, true), 409, 'ไม่สามารถรับเข้าคิวในสถานะนี้ได้');
            abort_unless((int) $fresh->version === (int) $row->version, 409, 'ข้อมูลเปลี่ยนแปลง กรุณาโหลดใหม่');
            abort_unless($fresh->date === $this->now()->toDateString(), 409, 'ยังไม่ถึงวันนัดหรือเลยวันนัดแล้ว');
            $now = $this->now();
            $status = $data['his_status'] ?? 'manual';
            $set = [
                'state' => 'WAITING', 'version' => $fresh->version + 1, 'checked_in_at' => $now, 'his_status' => $status,
            ];
            if (isset($data['his_frequency'])) {
                $set['his_frequency'] = (int) $data['his_frequency'];
            }
            if (isset($data['his_queue'])) {
                $set['his_queue'] = (int) $data['his_queue'];
            }
            if ($status === 'confirmed') {
                $set['his_written_at'] = $now;
            }
            if (isset($data['class_listno'])) {
                $set['class_listno'] = (int) $data['class_listno'];
            }
            if (isset($data['class_code'])) {
                $set['class_code'] = (string) $data['class_code'];
            }
            DB::table('queue_tickets')->where('id', $fresh->id)->update($set);
            $new = $this->ticket($fresh->id);
            $this->audit($status === 'confirmed' ? 'receive-his' : 'receive-manual', $fresh->point, $new, $fresh->state, $data['reason'] ?? null);
            $this->publish($new, 'QUEUE_STATUS_UPDATED');
            foreach ($this->query()->where('t.date', $fresh->date)->where('t.point', $fresh->point)
                ->where('t.id', '<>', $new->id)->whereNotIn('t.state', self::TERMINAL)->get() as $peer) {
                $this->publish($peer, 'QUEUE_SNAPSHOT_UPDATED');
            }

            return $new;
        });
    }

    /** The HIMPRO write outcome is unknown: freeze the ticket for medical-records reconciliation. */
    public function markAmbiguous(object $row, ?string $error = null): object
    {
        return $this->write(function () use ($row, $error) {
            $fresh = $this->ticket($row->id);
            abort_unless(in_array($fresh->state, self::RECEIVABLE, true) || $fresh->state === 'WAITING', 409, 'ไม่สามารถระบุสถานะรายการนี้ได้');
            DB::table('queue_tickets')->where('id', $fresh->id)->update([
                'his_status' => 'ambiguous', 'version' => $fresh->version + 1,
            ]);
            $new = $this->ticket($fresh->id);
            $this->audit('receive-ambiguous', $fresh->point, $new, $fresh->state, $error ? mb_substr($error, 0, 240) : null);

            return $new;
        });
    }

    public function publish(object $row, string $type)
    {
        $journeys = DB::table('patient_journeys')->where('id', $row->journey);
        $journeys->increment('version');
        $j = $journeys->first();
        $ahead = $this->waiting($row->point, $row->date)->pluck('t.id')->search($row->id);
        $called = DB::table('queue_tickets')->where('date', $row->date)->where('point', $row->point)->where('state', 'CALLED')
            ->orderByDesc('called_at')->orderByDesc('id')->value('number');
        Bus::emit($type, $j->id, $j->version, [
            'hash' => $j->hash, 'expires' => $j->expires, 'number' => $row->number, 'start' => $row->start, 'end' => $row->end,
            'date' => $row->date,
            'point' => $row->point, 'location' => $row->location ?? null, 'room' => $row->room, 'state' => $row->state, 'ahead' => $ahead === false ? null : $ahead,
            'called' => $called, 'revoked' => (bool) $j->revoked,
            'his_queue' => $row->his_queue ?? null, 'his_status' => $row->his_status ?? null,
            'his_oqueue_status' => $row->his_oqueue_status ?? null,
        ]);
    }

    public function document(object $row, string $action, ?string $reason)
    {
        $journeys = DB::table('patient_journeys')->where('id', $row->journey);
        $j = $journeys->first();
        $steps = $this->query()->where('t.journey', $row->journey)->orderBy('t.step')->get();
        $last = $steps->last();
        if ($action === 'print') {
            abort_if(session('point') !== null && session('point') !== $last->point, 403);
            abort_if($j->revoked || $j->expires <= $this->now()->timestamp, 409, 'QR ถูกยกเลิกหรือหมดอายุ');
            $first = $steps->first();
            $this->audit('print-request', $row->point, $row, null, $reason);

            return [
                'journey' => $j->id, 'token' => Crypt::decryptString($j->token), 'hn' => Crypt::decryptString($j->hn),
                'name' => Crypt::decryptString($j->name), 'date' => $first->date, 'number' => $first->number,
                'point' => $first->point, 'location' => $first->location, 'room' => $first->room, 'building' => $first->building, 'floor' => $first->floor,
                'start' => $first->start, 'end' => $first->end, 'steps' => $steps->map(fn ($s) => ['point' => $s->point, 'number' => $s->number, 'state' => $s->state]),
            ];
        }
        abort_unless($last->id === $row->id || ! in_array($row->state, self::TERMINAL, true), 409);
        DB::table('queue_tickets')->where('id', $row->id)->increment('version');
        $row = $this->ticket($row->id);
        $this->audit($action, $row->point, $row, $row->state, $reason);
        $journeys->update(['revoked' => true]);
        $this->publish($last, 'QR_TOKEN_REVOKED');
        if ($action === 'replace') {
            $token = bin2hex(random_bytes(32));
            $journeys->update(['revoked' => false, 'token' => Crypt::encryptString($token), 'hash' => hash('sha256', $token), 'expires' => $this->expiresFor($j->date)]);
            $this->publish($last, 'QUEUE_SNAPSHOT_UPDATED');
        }

        return $row;
    }
}
