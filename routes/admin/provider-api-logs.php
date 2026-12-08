<?php

use App\Modules\Admin\ProviderApiLogs\Http\Controllers\ProviderApiLogsController;
use Illuminate\Support\Facades\Route;

Route::get('/provider-api-logs', [ProviderApiLogsController::class, 'index'])
    ->middleware('permission:audit.view')
    ->name('provider-api-logs.index');

Route::get('/provider-api-logs/{log}', [ProviderApiLogsController::class, 'show'])
    ->middleware('permission:audit.view')
    ->name('provider-api-logs.show');
