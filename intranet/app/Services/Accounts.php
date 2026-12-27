<?php

namespace App\Services;

use App\Http\Controllers\StaffAuth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class Accounts
{
    public static function create(array $input, bool $bootstrap = false): void
    {
        $input['username'] = strtolower(trim($input['username']));
        $min = $bootstrap ? 8 : 12;
        $v = Validator::make($input, ['username' => ['required', 'regex:/^[a-z0-9._-]{3,50}$/D', 'unique:staff_accounts,username'], 'password' => "required|string|min:$min|max:72", 'role' => 'required|in:admin,operator,tv', 'point' => 'nullable|required_if:role,operator|exists:service_points,code'])->validate();
        if (strlen($v['password']) > 72) {
            throw ValidationException::withMessages(['password' => 'รหัสผ่านยาวเกิน 72 ไบต์']);
        }
        if ($bootstrap && DB::table('staff_accounts')->exists()) {
            throw new \RuntimeException('Already initialized');
        }
        $v['password'] = Hash::make($v['password']);
        if ($v['role'] === 'admin') {
            $v['point'] = null;
        }
        $id = DB::table('staff_accounts')->insertGetId($v + ['created_at' => now(), 'updated_at' => now()]);
        StaffAuth::log('created', $id);
    }
}
