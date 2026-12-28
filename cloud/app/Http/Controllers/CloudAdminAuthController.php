<?php

namespace App\Http\Controllers;

use App\Services\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Cloud dashboard sign-in with a Google Authenticator code (no static admin key
 * in the browser). The secret lives only in the VPS .env.
 */
final class CloudAdminAuthController extends Controller
{
    public function login(Request $r)
    {
        $data = $r->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/D']]);
        $secret = trim((string) config('flow.admin_totp_secret'));
        abort_if(strlen($secret) < 16, 503, 'ยังไม่ได้ตั้งค่า Google Authenticator สำหรับผู้ดูแล Cloud');

        $step = Totp::match($secret, $data['code']);
        abort_if($step === null, 422, 'รหัส Google Authenticator ไม่ถูกต้อง');
        $last = (int) Cache::get('cloud_admin.last_step', 0);
        abort_if($step <= $last, 409, 'รหัสนี้ถูกใช้แล้ว กรุณารอรหัสใหม่');
        Cache::forever('cloud_admin.last_step', $step);

        $r->session()->regenerate(true);
        $minutes = max(30, (int) config('flow.admin_session_minutes', 480));
        $until = time() + $minutes * 60;
        $r->session()->put(['cloud_admin_until' => $until, 'cloud_admin_step' => $step]);

        return ['ok' => true, 'until' => $until];
    }

    public function logout(Request $r)
    {
        $r->session()->forget(['cloud_admin_until', 'cloud_admin_step']);

        return ['ok' => true];
    }
}
