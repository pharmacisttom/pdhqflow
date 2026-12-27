<?php

namespace App\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

final class HimproWriteGateway
{
    public const OPERATIONS = ['hn_register', 'visit_create', 'queue_write'];

    public static function gates(): array
    {
        $flags = (array) config('himpro.flags', []);

        return [
            'live' => (bool) config('flow.live'),
            'read' => (bool) config('flow.read'),
            'write' => (bool) ($flags['write'] ?? false),
            'patient_write' => (bool) ($flags['patient_write'] ?? false),
            'visit_write' => (bool) ($flags['visit_write'] ?? false),
            'queue_write' => (bool) ($flags['queue_write'] ?? false),
            'facility' => config('flow.facility') ?: null,
        ];
    }

    /**
     * Execute a gated, idempotent write against HIMPRO 254.
     *
     * The write log lives on the 240 connection and is NOT wrapped in the caller's
     * queue transaction, so an ambiguous attempt survives a rollback. The caller
     * must record the returned status on its ticket.
     *
     * @return array{status:string, log_id:int, target_ref?:string|null, result?:mixed, replayed?:bool, error?:string|null}
     */
    public function execute(string $operation, string $correlation, string $idempotencyKey, array $payload, callable $writer): array
    {
        if (! in_array($operation, self::OPERATIONS, true)) {
            throw new InvalidArgumentException('Unsupported HIMPRO write operation');
        }
        if (strlen($idempotencyKey) !== 64 || ! ctype_xdigit($idempotencyKey)) {
            throw new InvalidArgumentException('Idempotency key must be a 64-char hex digest');
        }

        $gates = self::gates();
        $opFlag = match ($operation) {
            'hn_register' => $gates['patient_write'],
            // visit_create writes opd.opd + opd.oqueue together: both gates are required.
            'visit_create' => $gates['visit_write'] && $gates['queue_write'],
            'queue_write' => $gates['queue_write'],
        };
        abort_unless($gates['live'] && $gates['write'] && $opFlag, 503, 'ยังไม่เปิดสิทธิ์การเขียนข้อมูลไปยัง HIMPRO 254');

        $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $actor = session('actor') ?: 'system';

        $existing = DB::table('himpro_write_log')->where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $this->existing($existing, $payloadHash);
        }

        $now = now('Asia/Bangkok');
        try {
            $logId = DB::table('himpro_write_log')->insertGetId([
                'correlation' => $correlation,
                'operation' => $operation,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'status' => 'pending',
                'actor' => $actor,
                'ticket_id' => isset($payload['ticket_id']) ? (int) $payload['ticket_id'] : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (QueryException $e) {
            // Another request created the same idempotency key first.
            $existing = DB::table('himpro_write_log')->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $this->existing($existing, $payloadHash);
            }
            throw $e;
        }

        try {
            $result = $writer($payload);
            if (is_array($result)) {
                $targetRef = (string) ($result['target_ref'] ?? '');
                $stored = $result;
            } else {
                $targetRef = (string) $result;
                $stored = null;
            }
            if (trim($targetRef) === '') {
                throw new \RuntimeException('Empty target reference returned');
            }
            DB::table('himpro_write_log')->where('id', $logId)->update([
                'status' => 'confirmed',
                'target_ref' => mb_substr($targetRef, 0, 64),
                'result' => $stored === null ? null : json_encode($stored, JSON_UNESCAPED_UNICODE),
                'updated_at' => now('Asia/Bangkok'),
            ]);

            return ['status' => 'confirmed', 'log_id' => $logId, 'target_ref' => $targetRef, 'result' => $stored, 'replayed' => false];
        } catch (Throwable $e) {
            DB::table('himpro_write_log')->where('id', $logId)->update([
                'status' => 'ambiguous',
                'error' => mb_substr($e->getMessage(), 0, 240),
                'updated_at' => now('Asia/Bangkok'),
            ]);

            return ['status' => 'ambiguous', 'log_id' => $logId, 'error' => mb_substr($e->getMessage(), 0, 240), 'replayed' => false];
        }
    }

    private function existing(object $existing, string $payloadHash): array
    {
        abort_if($existing->payload_hash !== $payloadHash, 409, 'ข้อมูลคำขอไม่ตรงกับรายการเดิม');
        $base = ['log_id' => (int) $existing->id, 'replayed' => true, 'target_ref' => $existing->target_ref, 'error' => $existing->error];
        if ($existing->status === 'confirmed') {
            return $base + ['status' => 'confirmed', 'result' => $existing->result ? json_decode($existing->result, true) : null];
        }
        if (in_array($existing->status, ['ambiguous', 'pending'], true)) {
            return $base + ['status' => $existing->status];
        }
        abort(409, 'รายการเขียนเดิมถูกปิดแล้ว กรุณาลองส่งรายการใหม่');
    }
}
