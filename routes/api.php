<?php

use App\Http\Controllers\Api\OilLogController;
use Illuminate\Support\Facades\Route;

Route::post('/oil-logs', [OilLogController::class, 'store'])
    ->middleware(['esp32.auth', 'throttle:120,1'])
    ->name('api.oil-logs.store');
