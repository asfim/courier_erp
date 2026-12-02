<?php

use App\Modules\Integration\Http\Controllers\Api\V1\AuthApiController;
use App\Modules\Integration\Http\Controllers\Api\V1\EcommerceWebhookController;
use App\Modules\Integration\Http\Controllers\Api\V1\MerchantApiController;
use App\Modules\Integration\Http\Controllers\PwaSyncController;
use App\Modules\Integration\Http\Middleware\AuthenticateMerchantApi;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', [AuthApiController::class, 'health']);
    Route::post('/auth/login', [AuthApiController::class, 'login'])->middleware('throttle:15,1');

    Route::post('/webhooks/woocommerce/{merchantCode}', [EcommerceWebhookController::class, 'woocommerce']);
    Route::post('/webhooks/shopify/{merchantCode}', [EcommerceWebhookController::class, 'shopify']);

    Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
        Route::get('/auth/me', [AuthApiController::class, 'me']);
        Route::post('/auth/logout', [AuthApiController::class, 'logout']);
    });

    Route::middleware([AuthenticateMerchantApi::class, 'throttle:60,1'])->group(function () {
        Route::get('/parcels', [MerchantApiController::class, 'parcelsIndex']);
        Route::post('/parcels', [MerchantApiController::class, 'parcelStore']);
        Route::get('/parcels/{trackingNumber}', [MerchantApiController::class, 'parcelShow']);
        Route::post('/parcels/{trackingNumber}/cancel', [MerchantApiController::class, 'parcelCancel']);
        Route::post('/pricing/estimate', [MerchantApiController::class, 'estimateCharge']);
        Route::get('/wallet', [MerchantApiController::class, 'wallet']);
        Route::get('/settlements', [MerchantApiController::class, 'settlements']);
        Route::post('/pwa/sync', [PwaSyncController::class, 'sync']);
    });
});
