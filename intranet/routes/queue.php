<?php

use App\Http\Controllers\HimproController;
use App\Http\Controllers\QueueController;
use App\Http\Middleware\Staff;
use Illuminate\Support\Facades\Route;

Route::get('display', [QueueController::class, 'display']);
Route::middleware(Staff::class.':staff')->group(function () {
    Route::controller(QueueController::class)->group(function () {
        Route::get('board', 'board');
        Route::get('slots', 'slots');
        Route::get('reports', 'reports');
        Route::get('queue-history', 'history');
        Route::post('points', 'point');
        Route::post('slots', 'slot');
        Route::post('slots/bulk', 'slotsBulk');
        Route::post('tickets', 'issue');
        Route::get('tickets/{id}/patient', 'patient')->whereNumber('id');
        Route::post('tickets/{id}/receive', 'receive')->whereNumber('id');
        Route::post('arrival/lookup', 'arrivalLookup')->middleware('throttle:90,1');
        Route::post('tickets/{id}/{action}', 'action')->whereNumber('id');
        Route::post('call-next', 'next');
    });
    Route::post('himpro/patient-lookup', [HimproController::class, 'patientLookup'])->middleware('throttle:45,1');
});
