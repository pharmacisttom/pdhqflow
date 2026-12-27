<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Live workflow for HN registration requests that arrive from the VPS cloud
 * through Bus::sync() (HN_REGISTRATION_REQUEST events).
 *
 * Staff review the applicant profile, look for possible matches in HIMPRO 251
 * (pt.pt by document + DOB) and decide: กำลังตรวจสอบ / ขอข้อมูลเพิ่มเติม /
 * อนุมัติด้วย HN ที่มีอยู่จริง / ปฏิเสธ. The result is queued in the outbox and
 * pushed back to the cloud by the next flow:sync.
 *
 * Creating a brand-new HN in HIMPRO 254 remains manual (HN_REGISTER gate) —
 * staff enter the HN that medical records issued before approving a new patient.
 */
class HimRegistrationReview
{
    /** @return array{matches: array, ambiguous: bool} */
    public function candidates(array $profile): array
    {
        $kind = $profile['kind'] ?? '';
        if (! in_array($kind, ['thai', 'nonthai', 'pink', 'passport'], true)) {
            return ['matches' => [], 'ambiguous' => false];
        }
        if (app()->environment('testing')) {
            return [
                'matches' => array_map(fn ($hn) => [
                    'hn' => $hn, 'fullname' => 'Mock candidate', 'dob' => $profile['dob'] ?? null,
                ], MockHimpro::lookup($profile)),
                'ambiguous' => false,
            ];
        }

        return Hospital::matchRegistration($profile);
    }

    public function all(): array
    {
        return DB::table('reviews')
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'review' THEN 1 WHEN status = 'more' THEN 2 ELSE 3 END")
            ->orderByDesc('version')
            ->get()
            ->map(function ($row) {
                $profile = $this->profile($row);

                return [
                    'id' => $row->id,
                    'status' => $row->status,
                    'version' => (int) $row->version,
                    'hn' => $this->hn($row),
                    'profile' => $profile,
                    'candidates' => $this->candidates($profile),
                ];
            })->all();
    }

    /** @return array the reviewer's decision {status, version} */
    public function decide(string $id, array $data): array
    {
        return DB::transaction(function () use ($id, $data) {
            $row = DB::table('reviews')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_unless(in_array($row->status, ['pending', 'review'], true), 409, 'คำขอนี้ถูกดำเนินการไปแล้ว');
            abort_unless((int) $row->version === (int) $data['version'], 409, 'ข้อมูลเปลี่ยนแปลง กรุณาโหลดใหม่');

            $status = $data['status'];
            $profile = $this->profile($row);
            $version = $row->version + 1;
            $update = ['status' => $status, 'version' => $version];
            $result = ['status' => $status];

            if ($status === 'approved') {
                abort_unless(! empty($data['verified']), 422, 'ต้องยืนยันตัวตนก่อน');
                $hn = trim((string) ($data['hn'] ?? ''));
                abort_unless(preg_match('/^[A-Za-z0-9-]{1,32}$/', $hn) === 1, 422, 'กรุณาระบุ HN ให้ถูกต้อง');
                $found = $this->candidates($profile)['matches'] ?? [];
                $candidateHns = array_map(fn ($m) => is_array($m) ? ($m['hn'] ?? '') : (string) $m, $found);
                if ($candidateHns !== []) {
                    abort_unless(in_array($hn, $candidateHns, true), 422, 'HN ไม่ตรงกับผู้สมัครที่ค้นพบใน HIMPRO 251');
                } elseif (($profile['kind'] ?? '') === 'none') {
                    abort(409, 'ไม่มีเอกสารยืนยันตัวตน ต้องให้เวชระเบียนตรวจสอบก่อนออก HN');
                }
                $identity = $this->identityKey($profile);
                abort_if(DB::table('reviews')->where('identity', $identity)->where('id', '<>', $id)->exists(), 409, 'เอกสารนี้เคยได้รับอนุมัติไปแล้ว');
                $update += ['hn' => Crypt::encryptString($hn), 'identity' => $identity];
                $result['hn'] = $hn;
            }
            if (in_array($status, ['rejected', 'more'], true)) {
                abort_if(trim((string) ($data['reason'] ?? '')) === '', 422, 'กรุณาระบุเหตุผล');
            }

            DB::table('reviews')->where('id', $id)->update($update);
            DB::table('review_log')->insert([
                'review' => $id, 'actor' => session('actor') ?: 'system', 'status' => $status,
                'reason' => Crypt::encryptString((string) ($data['reason'] ?? '')), 'created_at' => now(),
            ]);
            Bus::emit($status === 'approved' ? 'HN_REGISTRATION_RESULT' : 'HN_REGISTRATION_STATUS', $id, $version, $result);

            return ['status' => $status, 'version' => $version];
        });
    }

    private function profile(object $row): array
    {
        try {
            // Bus::apply stores the profile with encrypt($array) (serialized payload).
            $profile = decrypt($row->body);
            if (is_string($profile)) {
                $profile = json_decode($profile, true);
            }
        } catch (\Throwable) {
            return [];
        }

        return is_array($profile) ? $profile : [];
    }

    private function hn(object $row): ?string
    {
        if ($row->hn === null || $row->hn === '') {
            return null;
        }
        try {
            return Crypt::decryptString($row->hn);
        } catch (\Throwable) {
            return null;
        }
    }

    private function identityKey(array $profile): string
    {
        $kind = $profile['kind'] ?? '';
        $document = mb_strtoupper(trim((string) ($profile['document'] ?? '')));
        $identity = match ($kind) {
            'none' => ['none', mb_strtolower((string) ($profile['name'] ?? '')), $profile['dob'] ?? ''],
            'thai', 'nonthai', 'pink' => ['id', $document],
            default => [$kind, mb_strtoupper((string) ($profile['country'] ?? '')), $document],
        };

        return hash_hmac('sha256', json_encode($identity, JSON_THROW_ON_ERROR), config('app.key'));
    }
}
