<?php

use App\Modules\Api\Flights\Http\Controllers\FlightController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')
    ->prefix('flights')
    ->as('flights.')
    ->controller(FlightController::class)
    ->group(function (): void {
        Route::post('/search-cache', 'searchCache')
            ->middleware('throttle:60,1')
            ->name('search-cache');

        Route::post('/ensure-session', 'ensureSession')
            ->middleware('throttle:30,1')
            ->name('ensure-session');

        Route::get('/calendar-hints', 'calendarHints')
            ->middleware('throttle:120,1')
            ->name('calendar-hints');
    });
