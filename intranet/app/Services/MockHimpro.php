<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class MockHimpro
{
    public static function lookup(array $p): array
    {
        if ($p['kind'] !== 'passport' || strtoupper($p['country']) !== 'ZZ' || $p['dob'] !== '1990-01-01') {
            return [];
        }

        return match (strtoupper($p['document'])) {
            'TEST-ONE' => ['DEMO-00001'],'TEST-TWO' => ['DEMO-00002', 'DEMO-00003'],default => []
        };
    }

    public static function decide(string $id, array $data): array
    {
        return DB::transaction(function () use ($id, $data) {
            $q = DB::table('reviews')->where('id', $id);
            $row = $q->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_unless($row->version === $data['version'] && in_array($row->status, ['pending', 'review']), 409);
            $profile = decrypt($row->body);
            $status = $data['status'];
            $version = $row->version + 1;
            $changes = compact('status', 'version');
            $result = compact('status');
            if ($status === 'approved') {
                abort_unless($data['verified'], 422, 'ต้องยืนยันตัวตนก่อน');
                $matches = self::lookup($profile);
                abort_if(count($matches) > 1 || in_array($profile['document'], ['TEST-LAG', 'TEST-UNKNOWN'], true), 409, 'ต้องตรวจสอบผลกับเวชระเบียน');
                if ($matches) {
                    abort_unless(($data['hn'] ?? null) === $matches[0], 422);
                    $hn = $matches[0];
                } else {
                    abort_if(! empty($data['hn']) || $profile['purpose'] === 'existing' || $profile['kind'] === 'none', 409, 'ไม่พบ HN ที่ยืนยันได้');
                    $hn = 'MOCK-'.strtoupper(bin2hex(random_bytes(8)));
                }
                $kind = in_array($profile['kind'], ['thai', 'nonthai', 'pink']) ? 'id' : $profile['kind'];
                $key = hash_hmac('sha256', json_encode([$kind, mb_strtoupper($profile['country']), mb_strtoupper($profile['document'])]), config('app.key'));
                abort_if(DB::table('reviews')->where('identity', $key)->exists(), 409);
                $changes += ['identity' => $key, 'hn' => encrypt($hn)];
                $result['hn'] = $hn;
            }
            abort_unless($q->where('version', $row->version)->update($changes), 409);
            DB::table('review_log')->insert(['review' => $id, 'actor' => session('actor'), 'status' => $status, 'reason' => encrypt($data['reason']), 'created_at' => now()]);
            Bus::emit($status === 'approved' ? 'HN_REGISTRATION_RESULT' : 'HN_REGISTRATION_STATUS', $id, $version, $result);

            return compact('status', 'version');
        });
    }
}
