<?php

use App\Http\Controllers\CloudAdminController;
use App\Http\Controllers\CloudAdminAuthController;
use App\Http\Controllers\PublicBoardController;
use App\Services\Bus;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// Public access is off by default. localhost/testing can opt in with CLOUD_PUBLIC_ENABLED=true;
// the VPS requires it (see AppServiceProvider for the remaining production checks).
if (! app()->environment('testing') && ! config('flow.public')) {
    Route::any('/{path?}', fn () => response('ยังไม่เปิดให้บริการระบบจองคิวออนไลน์ กรุณาติดต่อโรงพยาบาล', 503, ['Content-Type' => 'text/plain; charset=utf-8']))->where('path', '.*');

    return;
}
Route::view('/', 'app');
Route::get('board', fn () => redirect('/#/board'));
Route::prefix('api/v1')->group(function () {
    require __DIR__.'/registration.php';
    Route::get('health', fn () => ['ok' => true, 'service' => 'PDH QFlow cloud', 'time' => now('Asia/Bangkok')->toIso8601String()])->middleware('throttle:60,1');
    Route::get('portal/config', fn () => ['hn_online' => (bool) config('flow.hn_online')])->middleware('throttle:60,1');
    Route::get('public/board', [PublicBoardController::class, 'show'])->middleware('throttle:120,1');

    Route::post('public/journey', function (Request $r) {
        $token = $r->validate(['token' => 'required|string|min:32|max:256'])['token'];
        $row = DB::table('projections')->where('hash', hash('sha256', $token))->first();
        abort_unless($row, 404);
        $data = json_decode($row->snapshot, true);
        abort_if($data['revoked'] || $data['expires'] <= time(), 404);
        abort_unless(($data['date'] ?? null) === now('Asia/Bangkok')->toDateString(), 404, 'ลิงก์นี้ใช้ได้เฉพาะวันนัด');
        unset($data['hash'],$data['revoked']);

        return $data + ['updated' => $row->stamp];
    })->middleware('throttle:60,1');

    Route::get('admin/dashboard', [CloudAdminController::class, 'dashboard'])->middleware('throttle:30,1');
    Route::post('admin/login', [CloudAdminAuthController::class, 'login'])->middleware('throttle:30,1');
    Route::post('admin/logout', [CloudAdminAuthController::class, 'logout'])->middleware('throttle:60,1');

    // HMAC-signed pull/push used by the 240 intranet (no browser session, no CSRF).
    Route::post('sync/exchange', [Bus::class, 'exchange'])
        ->withoutMiddleware([ValidateCsrfToken::class, StartSession::class, ShareErrorsFromSession::class])
        ->middleware('throttle:240,1');
});
