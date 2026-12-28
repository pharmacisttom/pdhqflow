<?php

namespace App\Http\Controllers;

use App\Services\HimproUserAuth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class StaffAuth
{
    public static function log(string $event, ?int $id = null): void
    {
        DB::table('access_events')->insert(['staff_id' => $id, 'event' => $event, 'created_at' => now()]);
    }

    public static function valid(): bool
    {
        if (! session('actor')) {
            return false;
        }
        if (! session('staff_id')) {
            if (app()->environment('testing')) {
                return true;
            } session()->invalidate();
            session()->regenerateToken();

            return false;
        }
        $account = DB::table('staff_accounts')->where('id', session('staff_id'))->first();
        if (! $account || ! $account->active || $account->revision !== session('revision') ||
           session('started', 0) + 28800 <= time() || session('activity', 0) + 1800 <= time()) {
            self::log('expired', $account?->id);
            session()->invalidate();
            session()->regenerateToken();

            return false;
        }
        // The audit actor written back to HIMPRO must be the recorder name
        // hosdata.user.username (e.g. "ภก.จัตุพล กันทะมูล"), the same value
        // HIMPRO itself stores in opd.opd.reguser — not the login or the
        // lower-cased local staff_accounts.username used for the QFlow lookup.
        $actor = (string) session('actor');
        if ($actor === '') {
            $actor = $account->username;
        }
        // Existing sessions created before this change carry a login name;
        // resolve the display name from hosdata.user once per session.
        if (! session('himpro_actor_resolved')) {
            $himpro = null;
            if (config('flow.live') && config('flow.read') && ! app()->environment('testing')) {
                $himpro = app(HimproUserAuth::class)->find($account->username);
            }
            if (is_array($himpro)) {
                $display = (string) ($himpro['username'] ?? '');
                $actor = trim($display) !== '' ? $display : (string) ($himpro['userlogin'] ?? $account->username);
            } else {
                $actor = $account->username;
            }
            session(['himpro_actor_resolved' => true]);
        }
        session(['actor' => $actor, 'role' => $account->role, 'point' => $account->point]);

        return true;
    }

    public function identity()
    {
        self::valid();

        return [
            'actor' => session('actor'), 'role' => session('role'), 'point' => session('point'),
            'live' => config('flow.live'), 'lab' => (bool) config('flow.lab'),
            'bookingDays' => (int) config('himpro.booking_days', 90),
            'track' => (string) config('flow.track', ''),
            'cloud' => (string) config('flow.cloud_public', ''),
            'csrf' => csrf_token(),
        ];
    }

    public function login(Request $r)
    {
        abort_if(self::valid(), 409);
        $data = $r->validate(['username' => 'required|string|max:50', 'password' => 'required|string|max:128']);
        $name = strtolower($data['username']);
        $key = 'login:'.hash('sha256', $name);

        abort_if(RateLimiter::tooManyAttempts($key, 5), 429, 'กรุณารอ 5 นาทีแล้วลองใหม่');
        $user = DB::table('staff_accounts')->where('username', $name)->first();

        // Intranet staff use the original HIMPRO login (hosdata.user on 251,
        // read-only). Accounts without a HIMPRO user row keep the local QFlow
        // password fallback so the existing admin account still works.
        $himpro = null;
        if (config('flow.live') && config('flow.read') && ! app()->environment('testing')) {
            $himpro = app(HimproUserAuth::class)->find($name);
        }
        $matched = false;
        if ($himpro !== null) {
            $auth = app(HimproUserAuth::class);
            $matched = $auth->usable($himpro) && $auth->verify($himpro, $data['password']);
        } elseif ($user && $user->active && Hash::check($data['password'], $user->password)) {
            $matched = true;
        }

        if (! $matched) {
            RateLimiter::hit($key, 300);
            self::log('password_failed', $user?->id);
            abort(401, 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง หรือบัญชีถูกระงับ');
        }
        RateLimiter::clear($key);

        if (! $user) {
            // First HIMPRO login: create the QFlow authorisation row. HIMPRO
            // master users become admin; other HIMPRO users start as operator
            // (an admin can restrict their point in Manage staff).
            $id = DB::table('staff_accounts')->insertGetId([
                'username' => $name,
                'password' => Hash::make(Str::random(64)),
                'role' => ((int) ($himpro['master'] ?? 0) === 1) ? 'admin' : 'operator',
                'point' => null, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            self::log('himpro_provisioned', $id);
            $user = DB::table('staff_accounts')->where('id', $id)->first();
        }
        abort_if(! $user || ! $user->active, 401, 'บัญชีถูกระงับ');

        $actor = $user->username;
        if (is_array($himpro)) {
            $display = (string) ($himpro['username'] ?? '');
            $actor = trim($display) !== '' ? $display : (string) ($himpro['userlogin'] ?? $user->username);
        }
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        session(['staff_id' => $user->id, 'actor' => $actor, 'himpro_actor_resolved' => true, 'revision' => $user->revision, 'started' => time(), 'activity' => time()]);
        self::log('login', $user->id);

        return $this->identity();
    }

    public function logout(Request $r)
    {
        if (session('staff_id')) {
            self::log('logout', session('staff_id'));
        }
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return ['ok' => true, 'csrf' => csrf_token()];
    }

    public function password(Request $r)
    {
        $v = $r->validate(['current_password' => 'required|string', 'password' => 'required|string|min:12|max:72|confirmed|different:current_password']);
        $q = DB::table('staff_accounts')->where('id', session('staff_id'))->where('revision', session('revision'));
        abort_unless(Hash::check($v['current_password'], $q->value('password')), 422, 'รหัสผ่านเดิมไม่ถูกต้อง');
        abort_unless(strlen($v['password']) <= 72, 422, 'รหัสผ่านยาวเกิน 72 ไบต์');
        abort_unless($q->update(['password' => Hash::make($v['password']), 'revision' => DB::raw('revision+1'), 'updated_at' => now()]), 409);
        self::log('password_changed', session('staff_id'));

        return $this->logout($r);
    }
}
