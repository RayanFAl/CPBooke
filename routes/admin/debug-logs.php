<?php

use App\Modules\Admin\DebugLogs\Http\Controllers\DebugLogsController;
use Illuminate\Support\Facades\Route;

// TEMPORARY — remove after review
Route::get('/debug-logs', [DebugLogsController::class, 'index'])
    ->middleware('permission:audit.view')
    ->name('debug-logs.index');
