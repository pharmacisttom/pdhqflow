<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * "รับเข้าคิว": re-read the patient from HIMPRO 251, then (when the 254 write
 * gates and mappings are confirmed) write opd.opd + opd.oqueue through the
 * idempotent gateway and move the ticket to WAITING. Otherwise the step stays
 * in manual mode and only 240 qflow changes.
 */
final class ReceptionService
{
    public function __construct(
        private QueueEngine $queue,
        private PatientDirectory $directory,
        private PatientVerification $verification,
        private HimproWriteGateway $gateway,
        private HimproWritePolicy $policy,
        private OpdVisitWriter $writer,
        private VisitRechecker $rechecker,
    ) {}

    /** The booking-time verification record kept encrypted in arrivals.details. */
    public function snapshot(object $ticket): ?array
    {
        $row = DB::table('arrivals')->where('journey', $ticket->journey)->first();
        if (! $row) {
            return null;
        }
        try {
            $data = decrypt($row->details);
        } catch (Throwable) {
            return null;
        }

        return is_array($data) ? $data : null;
    }

    public function journey(object $ticket): object
    {
        return DB::table('patient_journeys')->where('id', $ticket->journey)->firstOrFail();
    }

    /**
     * Fresh 251 comparison for the arrival screen. Read-only.
     */
    public function inspect(int $ticketId, ?int $listno = null): array
    {
        $ticket = $this->queue->ticket($ticketId);
        $journey = $this->journey($ticket);
        $hn = Crypt::decryptString($journey->hn);
        $snapshot = $this->snapshot($ticket) ?? [];
        $listno ??= (int) ($ticket->class_listno ?: ($snapshot['class']['listno'] ?? 0));
        $check = $this->verification->inspect($hn, $snapshot, $listno, $this->queue->now()->toDateString());
        $point = DB::table('service_points')->where('code', $ticket->point)->first();
        $write = $this->policy->writeEnabled();

        return [
            'hn' => $hn,
            'listno' => $listno,
            'ok' => $check['ok'],
            'reasons' => $check['reasons'],
            'patient' => $check['patient'],
            'class' => $check['class'],
            'booked' => [
                'name' => Crypt::decryptString($journey->name),
                'patient' => $snapshot['patient'] ?? null,
                'class' => $snapshot['class'] ?? null,
                'source' => $snapshot['source'] ?? null,
                'verified_by' => $snapshot['verified_by'] ?? null,
                'verified_at' => $snapshot['verified_at'] ?? null,
            ],
            'mode' => $write ? 'himpro254' : 'manual',
            'missing' => $write && $point ? $this->policy->missingFor($point) : [],
        ];
    }

    /**
     * Receive one ticket into the queue. Returns the refreshed ticket row, whose
     * his_status tells the caller what happened: confirmed / manual / ambiguous.
     */
    public function receive(int $ticketId, int $version, int $listno, ?string $reason = null): object
    {
        $row = $this->queue->ticket($ticketId);
        abort_unless(in_array($row->state, QueueEngine::RECEIVABLE, true), 409, 'ไม่สามารถรับเข้าคิวในสถานะนี้ได้');
        abort_if($row->his_status === 'ambiguous', 409, 'รายการนี้อยู่ระหว่างรอเวชระเบียนกระทบยอด ห้ามส่งซ้ำ');
        abort_unless((int) $row->version === $version, 409, 'ข้อมูลเปลี่ยนแปลง กรุณาโหลดใหม่');
        $now = $this->queue->now();
        $today = $now->toDateString();
        abort_unless($row->date === $today, 409, 'ยังไม่ถึงวันนัดหรือเลยวันนัดแล้ว');
        if ($row->start && ($now->format('H:i') < $row->start || $now->format('H:i') >= $row->end)) {
            abort_if(trim((string) $reason) === '', 422, 'รับเข้านอกช่วงเวลานัด กรุณาระบุเหตุผล');
        }

        $journey = $this->journey($row);
        $hn = Crypt::decryptString($journey->hn);
        $snapshot = $this->snapshot($row) ?? [];
        $check = $this->verification->inspect($hn, $snapshot, $listno, $today, true);
        abort_if(! $check['ok'], 409, implode(' · ', $check['reasons']));
        $class = $check['class'];

        $point = DB::table('service_points')->where('code', $row->point)->first();
        abort_unless($point, 409, 'ไม่พบจุดบริการของคิวนี้');

        if (! $this->policy->writeEnabled()) {
            return $this->queue->receive($row, [
                'his_status' => 'manual', 'class_listno' => $listno, 'class_code' => $class['ptclass'] ?? null, 'reason' => $reason,
            ]);
        }

        $missing = $this->policy->missingFor($point);
        abort_if($missing !== [], 503, 'ยังตั้งค่าการเขียน HIMPRO 254 ไม่ครบ: '.implode(', ', $missing));

        $patient = $this->directory->forWrite($hn);
        abort_if(! $patient || trim((string) ($patient['cardid'] ?? '')) === '', 409, 'ไม่พบเลขบัตรประชาชนสำหรับบันทึก visit');
        $payload = $this->payload($row, $patient, $class, $point, $now);
        $attempt = (int) $row->his_attempt;
        $key = hash_hmac('sha256', "visit_create|{$row->id}|{$today}|{$attempt}", (string) config('app.key'));

        // Not inside QueueEngine::write(): the write log must survive a rollback.
        $result = $this->gateway->execute(
            'visit_create', (string) Str::uuid(), $key, $payload,
            fn (array $p) => $this->writer->write($p)
        );

        if ($result['status'] === 'confirmed') {
            $numbers = is_array($result['result'] ?? null) ? $result['result'] : [];
            $frequency = (int) ($numbers['frequency'] ?? 0);
            $queueNo = (int) ($numbers['queue'] ?? 0);
            if ($frequency < 1 || $queueNo < 1) {
                return $this->queue->markAmbiguous($row, 'HIMPRO ตอบกลับโดยไม่มีเลขครั้งที่/คิว');
            }
            $new = $this->queue->receive($row, [
                'his_status' => 'confirmed', 'his_frequency' => $frequency, 'his_queue' => $queueNo,
                'class_listno' => $listno, 'class_code' => $class['ptclass'] ?? null, 'reason' => $reason,
            ]);
            $this->recheck($new);

            return $this->queue->ticket($new->id);
        }

        if ($result['status'] === 'ambiguous') {
            return $this->queue->markAmbiguous($row, $result['error'] ?? null);
        }

        abort(409, 'รายการเขียน HIMPRO ยังดำเนินการไม่เสร็จ กรุณารอและตรวจสอบอีกครั้ง');
    }

    /**
     * Build the two HIMPRO 254 rows. frequency/queue are filled by OpdVisitWriter
     * from the allocator; everything else comes from pt.pt/pt.ptclass, the service
     * point mapping and the confirmed HIMPRO codes.
     */
    public function payload(object $ticket, array $patient, array $class, object $point, $now): array
    {
        $facility = (string) config('flow.facility');
        [$y, $m, $d] = PatientVerification::age($patient['dob'] ?? null, $now->toDateString());
        $period = $this->periodKey($now);

        return [
            'ticket_id' => (int) $ticket->id,
            'opd' => [
                'pcucode' => $facility,
                'regdate' => $now->toDateString(),
                'hn' => (string) $patient['hn'],
                'timereg' => $now->format('H:i:s'),
                'timestart' => $now->format('H:i'),
                'regperiod' => (string) config('himpro.codes.'.$period),
                'regroom' => $point->roomcode,
                'clinic' => $point->clinic,
                'sendScrRoom' => $point->send_scr_room,
                'fullname' => $patient['fullname'],
                'cardid' => (string) $patient['cardid'],
                'yage' => $y, 'mage' => $m, 'dage' => $d,
                'ptclass' => $class['ptclass'],
                'noptclass' => $class['classNo'] ?? null,
                'class_expire' => ($class['expire'] ?? null) ?: null,
                'hospmain' => $class['mainhos'] ?? null,
                'hospsub' => $class['subhos'] ?? null,
                'oldnew' => (string) config('himpro.codes.oldnew'),
                'comein' => (string) config('himpro.codes.comein'),
                'typevisit' => (string) config('himpro.codes.typevisit'),
                'reguser' => session('actor') ?: 'system',
            ],
            'oqueue' => [
                'pcucode' => $facility,
                'regdate' => $now->toDateString(),
                'hn' => (string) $patient['hn'],
                'regroom' => $point->roomcode,
                'status' => (string) config('himpro.codes.status'),
                'sendscrroom' => $point->send_scr_room,
            ],
        ];
    }

    public function periodKey($now): string
    {
        $time = $now->format('H:i');
        $morning = (string) config('himpro.periods.morning', '08:00');
        $afternoon = (string) config('himpro.periods.afternoon', '16:00');
        if ($time >= $afternoon) {
            return 'period_afternoon';
        }
        if ($time >= $morning) {
            return 'period_morning';
        }

        return 'period_night';
    }

    /** Best effort: the replica may lag, so a missing visit stays "pending". */
    public function recheck(object $ticket): void
    {
        try {
            $journey = $this->journey($ticket);
            $visits = $this->rechecker->visits(Crypt::decryptString($journey->hn));
        } catch (Throwable) {
            return;
        }
        $status = 'pending';
        $oqueueStatus = null;
        foreach ($visits as $entry) {
            $frequency = $entry['visit']['frequency'] ?? null;
            if ($frequency === null || (int) $frequency !== (int) $ticket->his_frequency) {
                continue;
            }
            $queues = $entry['queues'] ?? [];
            $queue = count($queues) === 1 ? ($queues[0]['number'] ?? null) : null;
            $status = $queue !== null && (int) $queue === (int) $ticket->his_queue ? 'matched' : 'mismatch';
            $oqueueStatus = count($queues) === 1 ? ($queues[0]['status'] ?? null) : null;
            break;
        }
        DB::table('queue_tickets')->where('id', $ticket->id)->update([
            'his_verify' => $status,
            'his_verified_at' => $status === 'matched' ? now('Asia/Bangkok') : null,
            'his_oqueue_status' => $oqueueStatus,
        ]);
    }
}
