<?php

use App\Modules\Api\SavedPassengers\Http\Controllers\SavedPassengerController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')
    ->prefix('saved-passengers')
    ->as('saved-passengers.')
    ->controller(SavedPassengerController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
        Route::get('/{savedPassenger}', 'show')->name('show');
        Route::put('/{savedPassenger}', 'update')->name('update');
        Route::post('/{savedPassenger}/link', 'link')
            ->middleware('throttle:20,1')
            ->name('link');
        Route::post('/{savedPassenger}/invite', 'invite')
            ->middleware('throttle:10,1')
            ->name('invite');
        Route::get('/{savedPassenger}/passport-image', 'showPassportImage')
            ->middleware('throttle:60,1')
            ->name('passport-image.show');
        Route::post('/{savedPassenger}/passport-image', 'uploadPassportImage')
            ->middleware('throttle:10,1')
            ->name('passport-image.store');
        Route::delete('/{savedPassenger}/passport-image', 'destroyPassportImage')
            ->middleware('throttle:10,1')
            ->name('passport-image.destroy');
        Route::delete('/{savedPassenger}', 'destroy')->middleware('throttle:20,1')->name('destroy');
    });
