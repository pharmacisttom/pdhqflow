<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegistrationRequest;
use App\Services\Registration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

final class RegistrationController extends Controller
{
    public function otp(Request $request): array
    {
        // Local/testing default returns the code in the response. On the VPS this is false
        // and the code is sent by SMTP (EMAIL_LIVE_SEND_ENABLED=true).
        $mock = app()->environment(['local', 'testing']) && (bool) config('flow.otp_mock');
        $emailRule = ['required', 'email:rfc', 'max:254'];
        if ($mock) {
            $emailRule[] = 'regex:/\.test$/iD';
        }
        $data = $request->validate([
            'email' => $emailRule,
            'locale' => 'required|in:th,en,my,km,lo,zh',
        ]);
        $request->session()->forget(['verified_email', 'verified_until', 'current_ref']);
        $id = (string) Str::uuid();
        $code = sprintf('%06d', random_int(0, 999999));
        DB::transaction(function () use ($id, $code) {
            DB::table('email_verifications')->insert([
                'id' => $id, 'digest' => Registration::digest($id.':'.$code),
                'expires_at' => now()->addMinutes(5),
            ]);
        });
        session(['challenge' => ['id' => $id] + $data]);

        if ($mock) {
            Registration::notify($id, 'otp', $data['locale'], 'mocked');

            return ['mockCode' => $code];
        }
        if (! config('flow.email_live')) {
            abort(503, 'ยังไม่ได้เปิดการส่งอีเมล กรุณาติดต่อโรงพยาบาล');
        }
        try {
            $text = $data['locale'] === 'th'
                ? "รหัสยืนยันอีเมล PDH QFlow ของคุณคือ {$code}\nใช้ได้ภายใน 5 นาที · หากคุณไม่ได้ขอรหัสนี้ กรุณาเพิกเฉยอีเมลฉบับนี้"
                : "Your PDH QFlow email verification code is {$code}\nIt expires in 5 minutes. If you did not request it, please ignore this e-mail.";
            Mail::raw($text, function ($message) use ($data) {
                $message->to($data['email'])->subject($data['locale'] === 'th'
                    ? 'รหัสยืนยันอีเมล · PDH QFlow โรงพยาบาลปลวกแดง'
                    : 'Your verification code · PDH QFlow');
            });
            Registration::notify($id, 'otp', $data['locale'], 'sent');
        } catch (\Throwable $e) {
            Registration::notify($id, 'otp', $data['locale'], 'failed');
            abort(503, 'ส่งรหัสยืนยันทางอีเมลไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        return ['sent' => true];
    }

    public function verify(Request $request): array
    {
        $code = $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/D']])['code'];
        $challenge = session('challenge');
        abort_unless($challenge, 422);
        $ok = DB::transaction(function () use ($challenge, $code) {
            $id = $challenge['id'];
            $query = DB::table('email_verifications')->where('id', $id);
            $otp = $query->lockForUpdate()->first();
            if (! $otp || $otp->verified_at || $otp->attempts >= 5 || $otp->expires_at <= now()->toDateTimeString()) {
                return false;
            }
            if (! hash_equals($otp->digest, Registration::digest($id.':'.$code))) {
                $query->increment('attempts');

                return false;
            }
            $query->update(['verified_at' => now()]);

            return true;
        });
        abort_unless($ok, 422, 'รหัสไม่ถูกต้องหรือหมดอายุ / Invalid or expired code');
        $request->session()->forget('challenge');
        $request->session()->migrate(true);
        session(['verified_email' => $challenge['email'], 'locale' => $challenge['locale'],
            'verified_until' => now()->addMinutes(30)->timestamp]);
        if ($request->filled('reference')) {
            $reference = $request->validate(['reference' => 'uuid'])['reference'];
            Registration::owned($reference);
            session(['current_ref' => $reference]);
        }

        return ['verified' => true];
    }

    public function store(RegistrationRequest $request): array
    {
        $profile = $request->safe()->only(['name', 'kind', 'purpose', 'dob']);
        $profile['document'] = $profile['kind'] === 'none' ? '' : $request->input('document');
        $profile['country'] = in_array($profile['kind'], ['passport', 'certificate', 'other'], true)
            ? $request->input('country') : '';
        $profile['guardian'] = (string) $request->input('guardian');
        $profile['additional'] = '';
        $reference = Registration::create($profile, session('verified_email'), session('locale'));
        session(['current_ref' => $reference]);

        return ['reference' => $reference];
    }

    public function status(string $reference): array
    {
        $row = Registration::owned($reference);

        return ['status' => $row->status, 'updated' => $row->updated_at];
    }

    public function additional(Request $request, string $reference): array
    {
        $validated = $request->validate(['additional' => 'required|string|max:500']);
        Registration::supplement($reference, $validated['additional']);

        return $this->status($reference);
    }

    public function card(Request $request): array
    {
        $reference = $request->header('X-Registration-Reference') ?: session('current_ref');
        abort_unless(is_string($reference) && Str::isUuid($reference), 404);
        $row = Registration::owned($reference);
        abort_unless($row->status === 'approved' && $row->hn, 403);

        return ['hn' => Crypt::decryptString($row->hn)];
    }

    public function clear(Request $request): array
    {
        $request->session()->invalidate();

        return ['cleared' => true];
    }
}
