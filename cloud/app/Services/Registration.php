<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class Registration
{
    public const NOTICE = 'demo-v4.0';

    public static function digest(string $value): string
    {
        return hash_hmac('sha256', $value, config('app.key'));
    }

    public static function notify(string $key, string $template, string $locale, string $status = 'mocked'): void
    {
        // A synthetic delivery receipt. No live transport or raw recipient in the audit trail.
        DB::table('email_notifications')->insert([
            'deduplication_key' => $key, 'template' => $template, 'locale' => $locale,
            'delivery_status' => $status, 'created_at' => now(),
        ]);
    }

    private static function record(string $reference, string $status, string $locale, string $event): void
    {
        DB::table('registration_status_history')->insert([
            'reference' => $reference, 'status' => $status, 'created_at' => now(),
        ]);
        self::notify($reference.':'.$event, $status, $locale);
    }

    public static function create(array $profile, string $email, string $locale): string
    {
        return DB::transaction(function () use ($profile, $email, $locale) {
            $reference = (string) Str::uuid();
            $doc = mb_strtoupper(trim($profile['document']));
            $identity = match ($profile['kind']) {
                'none' => ['none', mb_strtolower($profile['name']), $profile['dob']],
                'thai','nonthai','pink' => ['id', $doc],
                default => [$profile['kind'], mb_strtoupper($profile['country']), $doc],
            };
            $activeKey = self::digest(json_encode($identity, JSON_THROW_ON_ERROR));
            $created = DB::table('registration_requests')->insertOrIgnore([
                'reference' => $reference, 'active_key' => $activeKey,
                'owner' => self::digest($email),
                'email' => Crypt::encryptString($email),
                'profile' => Crypt::encryptString(json_encode($profile, JSON_THROW_ON_ERROR)),
                'locale' => $locale, 'notice' => self::NOTICE, 'status' => 'submitted',
                'request_version' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            abort_unless($created, 409, 'ไม่สามารถส่งคำขอซ้ำได้ กรุณาติดต่อเวชระเบียน');
            self::record($reference, 'submitted', $locale, 'request:1');
            Bus::emit('HN_REGISTRATION_REQUEST', $reference, 1, $profile);

            return $reference;
        });
    }

    public static function owned(string $reference, bool $lock = false): object
    {
        $email = session('verified_email');
        abort_unless(is_string($email) && session('verified_until', 0) > now()->timestamp, 401);
        $query = DB::table('registration_requests')->where([
            'reference' => $reference, 'owner' => self::digest($email),
        ]);
        $row = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($row, 404);

        return $row;
    }

    public static function supplement(string $reference, string $additional): void
    {
        DB::transaction(function () use ($reference, $additional) {
            $row = self::owned($reference, true);
            abort_unless($row->status === 'more', 409);
            $profile = json_decode(Crypt::decryptString($row->profile), true, 512, JSON_THROW_ON_ERROR);
            $profile['additional'] = $additional;
            $version = $row->request_version + 1;
            DB::table('registration_requests')->where('reference', $reference)->update([
                'profile' => Crypt::encryptString(json_encode($profile, JSON_THROW_ON_ERROR)),
                'status' => 'submitted', 'request_version' => $version, 'updated_at' => now(),
            ]);
            self::record($reference, 'submitted', $row->locale, 'request:'.$version);
            Bus::emit('HN_REGISTRATION_REQUEST', $reference, $version, $profile);
        });
    }

    public static function receive(string $reference, int $version, array $payload): void
    {
        Validator::make($payload, [
            'status' => 'required|string|in:review,more,rejected,approved',
            'hn' => ['required_if:status,approved', 'nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9-]+$/D'],
        ])->validate();
        DB::transaction(function () use ($reference, $version, $payload) {
            $row = DB::table('registration_requests')->where('reference', $reference)->lockForUpdate()->first();
            abort_unless($row, 404);
            if ($row->result_version >= $version) {
                return;
            }
            abort_if(in_array($row->status, ['approved', 'rejected'], true), 409);
            $status = $payload['status'];
            DB::table('registration_requests')->where('reference', $reference)->update([
                'status' => $status, 'result_version' => $version, 'updated_at' => now(),
                'active_key' => $status === 'rejected' ? null : $row->active_key,
                'hn' => $status === 'approved' ? Crypt::encryptString($payload['hn']) : null,
            ]);
            self::record($reference, $status, $row->locale, 'result:'.$version);
        });
    }
}
