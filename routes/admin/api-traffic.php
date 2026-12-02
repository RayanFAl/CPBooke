<?php

use App\Modules\Admin\ApiTraffic\Http\Controllers\ApiTrafficController;
use Illuminate\Support\Facades\Route;

Route::get('/api-traffic', [ApiTrafficController::class, 'index'])
    ->middleware('permission:audit.view')
    ->name('api-traffic.index');

Route::get('/api-traffic/{log}', [ApiTrafficController::class, 'show'])
    ->middleware('permission:audit.view')
    ->name('api-traffic.show');
