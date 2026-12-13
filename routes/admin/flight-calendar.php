<?php

use App\Modules\Admin\FlightCalendar\Http\Controllers\FlightCalendarController;
use App\Modules\Admin\FlightCalendar\Http\Controllers\FlightSearchCacheController;
use Illuminate\Support\Facades\Route;

Route::get('/flight-calendar', [FlightCalendarController::class, 'index'])
    ->middleware('permission:settings.manage')
    ->name('flight-calendar.index');

Route::get('/flight-calendar/provider-status', [FlightCalendarController::class, 'providerStatus'])
    ->middleware('permission:settings.manage')
    ->name('flight-calendar.provider-status');

Route::post('/flight-calendar/provider-credentials', [FlightCalendarController::class, 'storeProviderCredentials'])
    ->middleware('permission:settings.manage')
    ->name('flight-calendar.provider-credentials');

Route::post('/flight-calendar/provider-test', [FlightCalendarController::class, 'testProvider'])
    ->middleware('permission:settings.manage')
    ->name('flight-calendar.provider-test');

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

Route::get('/flight-calendar/search-cache', [FlightSearchCacheController::class, 'index'])
    ->middleware('permission:settings.manage')
    ->name('flight-calendar.search-cache');

Route::post('/flight-calendar/search-cache/refresh', [FlightSearchCacheController::class, 'refresh'])
    ->middleware('permission:settings.manage')
    ->name('flight-calendar.search-cache.refresh');

Route::post('/flight-calendar/search-cache/forget', [FlightSearchCacheController::class, 'destroy'])
    ->middleware('permission:settings.manage')
    ->name('flight-calendar.search-cache.forget');
