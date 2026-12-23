<?php

use App\Modules\Api\SavedPassengers\Http\Controllers\MePassengerController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')
    ->prefix('me')
    ->as('me.')
    ->controller(MePassengerController::class)
    ->group(function (): void {
        Route::get('/passenger', 'show')->name('passenger.show');
        Route::put('/passenger', 'update')->middleware('throttle:20,1')->name('passenger.update');
        Route::get('/passenger/passport-image', 'showPassportImage')
            ->middleware('throttle:60,1')
            ->name('passenger.passport-image.show');
        Route::post('/passenger/passport-image', 'uploadPassportImage')
            ->middleware('throttle:10,1')
            ->name('passenger.passport-image.store');
        Route::delete('/passenger/passport-image', 'destroyPassportImage')
            ->middleware('throttle:10,1')
            ->name('passenger.passport-image.destroy');
    });
