<?php

use App\Http\Controllers\HimproController;
use App\Http\Controllers\HnRegistrationController;
use App\Http\Controllers\StaffAuth;
use App\Http\Middleware\Staff;
use App\Services\Bus;
use App\Services\MockHimpro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('session', [StaffAuth::class, 'identity']);
Route::post('login', [StaffAuth::class, 'login'])->middleware('throttle:15,1');
Route::post('logout', [StaffAuth::class, 'logout']);
Route::post('password', [StaffAuth::class, 'password'])->middleware([Staff::class, 'throttle:5,1']);
Route::post('activity', fn () => ['ok' => true])->middleware(Staff::class);
Route::middleware(Staff::class.':admin')->group(function () {
    Route::get('sync', fn () => Bus::stats());
    Route::post('sync', fn () => Bus::sync())->middleware('throttle:20,1');
    Route::get('himpro/status', [HimproController::class, 'status']);
    Route::post('himpro/reconcile/{id}', [HimproController::class, 'reconcile'])->whereNumber('id');
    Route::get('himpro/references', [HimproController::class, 'references']);
    if (app()->environment('testing')) {
        Route::get('records', fn () => DB::table('reviews')->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'review' THEN 1 ELSE 2 END")->get()->map(function ($row) {
            $profile = decrypt($row->body);

            return $profile + ['id' => $row->id, 'status' => $row->status, 'version' => $row->version, 'candidates' => MockHimpro::lookup($profile)];
        }));
        Route::post('records/{id}', function (Request $r, string $id) {
            $data = $r->validate(['status' => 'required|in:review,more,approved,rejected', 'version' => 'required|integer', 'verified' => 'required_if:status,approved|boolean', 'reason' => 'required|string|max:250', 'hn' => 'nullable|string|max:32']);

            return MockHimpro::decide($id, $data);
        })->whereUuid('id');
    } else {
        // Live review of HN requests synchronised from the VPS cloud.
        Route::get('records', [HnRegistrationController::class, 'index'])->middleware('throttle:60,1');
        Route::post('records/{id}', [HnRegistrationController::class, 'decide'])->whereUuid('id');
    }
});

require __DIR__.'/accounts.php';
