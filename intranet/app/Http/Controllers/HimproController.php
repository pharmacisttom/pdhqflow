<?php

namespace App\Http\Controllers;

use App\Services\HimproWriteGateway;
use App\Services\HimproWritePolicy;
use App\Services\Hospital;
use App\Services\PatientDirectory;
use App\Services\QueueEngine;
use App\Services\ReceptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class HimproController extends Controller
{
    public function __construct(private QueueEngine $queue, private ReceptionService $reception) {}

    public function status(HimproWritePolicy $policy)
    {
        $counts = DB::table('himpro_write_log')
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $ambiguous = DB::table('himpro_write_log')
            ->where('status', 'ambiguous')
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'ticket_id', 'correlation', 'operation', 'status', 'error', 'actor', 'created_at', 'target_ref']);

        return response()->json([
            'gates' => HimproWriteGateway::gates(),
            'counts' => $counts,
            'ambiguous' => $ambiguous,
            'readiness' => $policy->report(),
            'booking_days' => (int) config('himpro.booking_days', 90),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Medical records settle an ambiguous 254 write by hand. A confirmed
     * visit_create needs the frequency and HIS queue number that were found in
     * HIMPRO; the ticket then becomes WAITING. A failed write can be retried
     * (new attempt key) from the arrival screen.
     */
    public function reconcile(Request $request, int $id)
    {
        $v = $request->validate([
            'status' => 'required|in:confirmed,failed',
            'target_ref' => 'nullable|required_if:status,confirmed|string|max:64',
            'frequency' => 'nullable|integer|min:1',
            'queue' => 'nullable|integer|min:1',
        ]);
        $log = DB::table('himpro_write_log')->where('id', $id)->first();
        abort_unless($log, 404);
        abort_unless(in_array($log->status, ['ambiguous', 'pending'], true), 409, 'รายการนี้ปิดแล้ว');
        if ($v['status'] === 'confirmed' && $log->operation === 'visit_create') {
            abort_if(empty($v['frequency']) || empty($v['queue']), 422, 'ต้องระบุเลขครั้งที่ (frequency) และเลขคิว HIS (queue) ที่ตรวจพบใน HIMPRO');
        }

        $now = now('Asia/Bangkok');
        DB::transaction(function () use ($log, $v, $now) {
            DB::table('himpro_write_log')->where('id', $log->id)->update([
                'status' => $v['status'],
                'target_ref' => $v['target_ref'] ?? $log->target_ref,
                'result' => isset($v['frequency'], $v['queue'])
                    ? json_encode(['frequency' => (int) $v['frequency'], 'queue' => (int) $v['queue']])
                    : $log->result,
                'reconciled_by' => session('actor'),
                'reconciled_at' => $now,
                'updated_at' => $now,
            ]);
            if ($log->ticket_id && $v['status'] === 'failed') {
                DB::table('queue_tickets')->where('id', $log->ticket_id)->update([
                    'his_status' => 'failed', 'his_attempt' => DB::raw('his_attempt + 1'),
                    'version' => DB::raw('version + 1'),
                ]);
            }
        });

        if ($log->ticket_id && $v['status'] === 'confirmed' && $log->operation === 'visit_create') {
            $ticket = DB::table('queue_tickets')->where('id', $log->ticket_id)->first();
            if ($ticket && in_array($ticket->state, QueueEngine::RECEIVABLE, true)) {
                try {
                    $fresh = $this->queue->ticket($ticket->id);
                    $new = $this->queue->receive($fresh, [
                        'his_status' => 'confirmed', 'his_frequency' => (int) $v['frequency'], 'his_queue' => (int) $v['queue'],
                        'class_listno' => $fresh->class_listno, 'class_code' => $fresh->class_code,
                    ]);
                    $this->reception->recheck($new);
                } catch (Throwable $e) {
                    // The log is settled; a stale ticket can still be reconciled on the next refresh.
                }
            }
        }

        return ['ok' => true];
    }

    public function references()
    {
        return response()->json(Hospital::references())->header('Cache-Control', 'private, no-store');
    }

    public function patientLookup(Request $request, PatientDirectory $directory)
    {
        $hn = $request->validate(['hn' => ['required', 'string', 'regex:/^[A-Z0-9-]{1,30}$/D']])['hn'];
        $patient = $directory->find($hn);

        return response()->json([
            'source' => $directory->source(),
            'patient' => $patient,
        ])->header('Cache-Control', 'private, no-store');
    }
}
