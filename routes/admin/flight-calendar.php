<?php

use App\Modules\Admin\FlightCalendar\Http\Controllers\FlightCalendarController;
use Illuminate\Support\Facades\Route;

Route::get('/flight-calendar', [FlightCalendarController::class, 'index'])
    ->middleware('permission:settings.manage')
    ->name('flight-calendar.index');

Route::post('/flight-calendar/fill', [FlightCalendarController::class, 'fill'])
    ->middleware('permission:settings.manage')
    ->name('flight-calendar.fill');

Route::post('/flight-calendar/run-queue', [FlightCalendarController::class, 'runQueue'])
    ->middleware('permission:settings.manage')
    ->name('flight-calendar.run-queue');

Route::post('/flight-calendar/cache-settings', [FlightCalendarController::class, 'updateCacheSettings'])
    ->middleware('permission:settings.manage')
    ->name('flight-calendar.cache-settings');

Route::post('/flight-calendar/warm-now', [FlightCalendarController::class, 'warmNow'])
    ->middleware('permission:settings.manage')
    ->name('flight-calendar.warm-now');
