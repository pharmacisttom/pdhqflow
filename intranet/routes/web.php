<?php

use App\Http\Controllers\QueueController;
use App\Http\Middleware\Staff;
use Illuminate\Support\Facades\Route;

Route::view('/', 'app');

// Public, login-free patient queue tracking. The 64-char token is the QR secret;
// the page and API never contain the patient's name or HN.
Route::get('track/{token}', fn (string $token) => view('track', compact('token')))
    ->where('token', '[A-Za-z0-9]{32,128}');

Route::prefix('api/v1')->group(function () {
    if (file_exists(__DIR__.'/staff.php')) {
        require __DIR__.'/staff.php';
    }
    Route::get('track/{token}', [QueueController::class, 'track'])
        ->where('token', '[A-Za-z0-9]{32,128}')->middleware('throttle:90,1');
    Route::middleware(Staff::class)->group(__DIR__.'/queue.php');
});
