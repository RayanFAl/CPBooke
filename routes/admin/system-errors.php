<?php

use App\Modules\Admin\SystemErrors\Http\Controllers\SystemErrorsController;
use Illuminate\Support\Facades\Route;

Route::get('/system-errors', [SystemErrorsController::class, 'index'])
    ->middleware('permission:audit.view')
    ->name('system-errors.index');
