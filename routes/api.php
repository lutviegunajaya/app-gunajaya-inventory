<?php

use App\Http\Controllers\Webhook\MarketplaceWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('webhooks')
    ->middleware('throttle:marketplace-webhook')
    ->group(function () {
        Route::post('/shopee', [MarketplaceWebhookController::class, 'shopee'])->name('webhooks.shopee');
        Route::post('/tiktok', [MarketplaceWebhookController::class, 'tiktok'])->name('webhooks.tiktok');
    });
