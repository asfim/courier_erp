<?php

use App\Modules\Integration\Http\Controllers\Api\V1\AuthApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', [AuthApiController::class, 'health']);
    Route::post('/auth/login', [AuthApiController::class, 'login'])->middleware('throttle:15,1');

    Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
        Route::get('/auth/me', [AuthApiController::class, 'me']);
        Route::post('/auth/logout', [AuthApiController::class, 'logout']);
    });
});
