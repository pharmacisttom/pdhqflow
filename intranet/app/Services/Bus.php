<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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
        abort_unless($e['type'] === 'HN_REGISTRATION_REQUEST', 422);
        $profile = Validator::make($p, ['name' => 'required|string|max:250', 'dob' => 'required|date_format:Y-m-d', 'kind' => 'required|in:thai,nonthai,pink,passport,certificate,other,none', 'document' => 'present|string|max:100', 'country' => 'present|string|max:100', 'guardian' => 'present|string|max:250', 'additional' => 'present|string|max:500', 'purpose' => 'required|in:new,existing'])->validated();
        $row = DB::table('reviews')->where('id', $id)->lockForUpdate()->first();
        abort_if($row && $row->status !== 'more', 409);
        DB::table('reviews')->updateOrInsert(['id' => $id], ['body' => encrypt($profile), 'version' => ($row->version ?? 0) + 1, 'status' => 'pending']);
    }

    public static function sync(): array
    {
        abort_unless(config('flow.sync_enabled') || app()->environment('testing'), 503, 'ยังไม่เปิดการเชื่อมต่อ VPS');
        $base = rtrim((string) (config('flow.cloud_url') ?: config('flow.portal')), '/');
        $endpoint = str_ends_with($base, '/api/v1') ? $base.'/sync/exchange' : $base.'/api/v1/sync/exchange';
        $parts = parse_url($endpoint);
        $local = in_array($parts['host'] ?? '', ['localhost', '127.0.0.1'], true);
        abort_if(($parts['scheme'] ?? '') !== 'https' && ! $local, 503, 'ต้องเชื่อมต่อ Cloud ผ่าน HTTPS');
        $nonce = (string) Str::uuid();
        $ack = DB::table('inbox')->where('acked', false)->limit(200)->pluck('event')->all();
        $raw = json_encode(compact('ack', 'nonce') + ['time' => time(), 'events' => self::lease()]);
        try {
            $response = Http::timeout(20)->withoutRedirecting()->withHeaders(['X-Signature' => self::sign($raw, 'request')])->acceptJson()->withBody($raw, 'application/json')->post($endpoint);
            abort_unless($response->ok(), 503);
            $data = self::verify($response->body(), (string) $response->header('X-Signature'), $nonce);
            self::consume($data);
            DB::table('inbox')->whereIn('event', $ack)->update(['acked' => true]);
            Cache::forever('last_sync', now()->toIso8601String());

            return self::stats();
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            abort(503, 'ซิงก์ไม่สำเร็จ ตรวจสอบ Cloud VPS และกุญแจเชื่อมต่อ');
        }
    }

    public static function stats(): array
    {
        $q = DB::table('outbox')->where('sent', false);

        return ['pending' => (clone $q)->where('attempts', '<', 10)->count(), 'failed' => $q->where('attempts', '>=', 10)->count(), 'sent' => DB::table('outbox')->where('sent', true)->count(), 'received' => DB::table('inbox')->count(), 'last' => Cache::get('last_sync')];
    }
}
