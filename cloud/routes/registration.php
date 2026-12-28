<?php

use App\Http\Controllers\RegistrationController;
use App\Http\Middleware\EnsureHnOnline;
use Illuminate\Support\Facades\Route;

Route::controller(RegistrationController::class)->group(function () {
    // Clearing the local e-mail session is always allowed so a visitor can
    // leave the form after the switch has been closed.
    Route::post('auth/email/clear', 'clear');

    Route::middleware(EnsureHnOnline::class)->group(function () {
        Route::post('auth/email/otp', 'otp')->middleware('throttle:5,1,reg7-');
        Route::post('auth/email/verify', 'verify')->middleware('throttle:15,1,reg8-');
        Route::post('registrations', 'store')->middleware('throttle:10,1,reg10-');
        Route::get('registrations/{reference}/status', 'status')->whereUuid('reference')->middleware('throttle:60,1,reg11-');
        Route::post('registrations/{reference}/additional-information', 'additional')->whereUuid('reference')->middleware('throttle:10,1,reg12-');
        Route::get('patient/hn', 'card')->middleware('throttle:10,1,reg13-');
        Route::get('patient/card', 'card')->middleware('throttle:10,1,reg14-');
    });
});
