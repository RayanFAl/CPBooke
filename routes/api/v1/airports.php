<?php

use App\Modules\Api\Airports\Http\Controllers\AirportController;
use Illuminate\Support\Facades\Route;

Route::prefix('airports')
    ->as('airports.')
    ->middleware('throttle:60,1')
    ->controller(AirportController::class)
    ->group(function (): void {
        Route::get('/featured', 'featured')->name('featured');
        Route::get('/nearby', 'nearby')->name('nearby');
        Route::get('/', 'index')->name('index');
    });
