<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class Bus
{
    public static function emit(string $type, string $aggregate, int $version, array $payload): void
    {
        $id = (string) Str::uuid();
        $event = compact('id', 'type', 'aggregate', 'version', 'payload') + ['schema' => '4.0', 'time' => time(), 'key' => $id, 'source' => config('flow.side'), 'correlation' => $aggregate];
        DB::table('outbox')->insert(['event' => $id, 'body' => encrypt($event)]);
    }

    public static function sign(string $raw, string $direction): string
    {
        $key = (string) config('flow.key');
        abort_unless(strlen($key) >= 32, 503, 'SYNC_SHARED_KEY ยังไม่ได้ตั้งค่า');

        return hash_hmac('sha256', $direction."\n".$raw, $key);
    }

    public static function verify(string $raw, string $signature, string $direction): array
    {
        abort_unless(hash_equals(self::sign($raw, $direction), $signature), 403);
        $batch = json_decode($raw, true);
        abort_unless(is_array($batch) && abs(time() - ($batch['time'] ?? 0)) < 90 && Str::isUuid($batch['nonce'] ?? ''), 403);
        Validator::make($batch, ['ack' => 'present|array|max:200', 'ack.*' => 'uuid', 'events' => 'present|array|max:100'])->validate();
        DB::table('nonces')->where('stamp', '<', time() - 300)->delete();
        abort_unless(DB::table('nonces')->insertOrIgnore(['nonce' => $batch['nonce'], 'stamp' => time()]), 409);

        return $batch;
    }

    public static function lease(): array
    {
        return DB::transaction(function () {
            $rows = DB::table('outbox')->where('sent', false)->where('attempts', '<', 10)->where('available', '<=', time())->orderBy('id')->lockForUpdate()->limit(100)->get();
            $events = [];
            foreach ($rows as $row) {
                DB::table('outbox')->where('id', $row->id)->update(['available' => time() + min(600, 10 * 2 ** $row->attempts), 'attempts' => $row->attempts + 1]);
                $events[] = decrypt($row->body);
            }

            return $events;
        });
    }

    public static function consume(array $batch): array
    {
        DB::table('outbox')->whereIn('event', $batch['ack'])->update(['sent' => true]);
        $accepted = [];
        foreach ($batch['events'] as $event) {
            DB::transaction(function () use ($event) {
                $e = Validator::make($event, ['schema' => 'required|in:4.0', 'id' => 'required|uuid', 'key' => 'required|same:id', 'type' => 'required|string', 'correlation' => 'required|string', 'aggregate' => 'required|uuid', 'time' => 'required|integer', 'version' => 'required|integer|min:1', 'payload' => 'required|array', 'source' => 'required|in:'.(config('flow.side') === 'cloud' ? 'intranet' : 'cloud')])->validate();
                $id = $e['aggregate'];
                $v = $e['version'];
                $p = $e['payload'];
                $latest = DB::table('inbox')->where('aggregate', $id)->orderByDesc('version')->lockForUpdate()->value('version');
                if (! DB::table('inbox')->insertOrIgnore(['event' => $e['id'], 'aggregate' => $id, 'version' => $v])) {
                    return;
                }
                if ($latest >= $v) {
                    return;
                }
                self::apply($id, $v, $p, $e);
            }, 3);
            $accepted[] = $event['id'];
        }

        return $accepted;
    }

    private static function apply($id, $v, $p, $e): void
    {
        if (in_array($e['type'], ['HN_REGISTRATION_RESULT', 'HN_REGISTRATION_STATUS'], true)) {
            Registration::receive($id, $v, $p);

            return;
        }
        abort_unless(in_array($e['type'], ['QUEUE_SNAPSHOT_UPDATED', 'QUEUE_TICKET_ISSUED', 'QUEUE_TRANSFERRED', 'QUEUE_CALLED', 'QUEUE_SKIPPED', 'QUEUE_COMPLETED', 'QUEUE_CANCELLED', 'QUEUE_STATUS_UPDATED', 'QR_TOKEN_REVOKED'], true), 422);
        $safe = Validator::make($p, [
            'hash' => 'required|string|size:64', 'number' => 'required|string|max:40', 'point' => 'required|string|max:30', 'location' => 'nullable|string|max:100', 'room' => 'nullable|string|max:100',
            'start' => 'nullable|string', 'end' => 'nullable|string', 'expires' => 'required|integer', 'state' => 'required|string|max:40',
            'called' => 'nullable|string|max:40', 'ahead' => 'nullable|integer|min:0', 'revoked' => 'required|boolean',
            'his_queue' => 'nullable|integer|min:1', 'his_status' => 'nullable|string|max:20',
            'his_oqueue_status' => 'nullable|string|max:10',
        ])->validated();
        DB::table('projections')->updateOrInsert(['id' => $id], ['hash' => $safe['hash'], 'snapshot' => json_encode($safe), 'stamp' => $e['time']]);
    }

    public function exchange(Request $r)
    {
        abort_unless(config('flow.sync_enabled') || config('flow.mock') || app()->environment('testing'), 503, 'ยังไม่เปิดการเชื่อมต่อซิงก์');
        $batch = self::verify($r->getContent(), (string) $r->header('X-Signature'), 'request');
        $ack = self::consume($batch);
        $raw = json_encode(['ack' => $ack, 'events' => self::lease(), 'nonce' => (string) Str::uuid(), 'time' => time()]);

        return response($raw,200,['Content-Type' => 'application/json', 'X-Signature' => self::sign($raw,$batch['nonce'])]);
    }
}
