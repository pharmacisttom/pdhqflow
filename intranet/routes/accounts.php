<?php

use App\Http\Controllers\StaffAuth;
use App\Http\Middleware\Staff;
use App\Services\Accounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::middleware(Staff::class.':admin')->group(function () {
    Route::get('accounts', fn () => DB::table('staff_accounts')->orderBy('username')->get(['id', 'username', 'role', 'point', 'active']));
    Route::post('accounts', function (Request $r) {
        Accounts::create($r->only('username', 'password', 'role', 'point'));

        return ['ok' => true];
    });
    Route::post('accounts/{id}/access', function (Request $r, int $id) {
        $active = $r->validate(['active' => 'required|boolean'])['active'];
        abort_if($id === session('staff_id'), 403, 'ไม่สามารถระงับบัญชีตนเอง');
        DB::transaction(function () use ($id, $active) {
            abort_unless(DB::table('staff_accounts')->where('id', $id)->update(['active' => $active, 'revision' => DB::raw('revision+1'), 'updated_at' => now()]), 404);
            StaffAuth::log($active ? 'enabled' : 'disabled', $id);
        });

        return ['ok' => true];
    })->whereNumber('id');
});
