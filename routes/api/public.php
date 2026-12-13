<?php

use App\Http\Controllers\Api\PublicPlanController;
use App\Http\Controllers\Api\PublicShopController;
use App\Http\Controllers\Api\ShopCodeController;
use App\Http\Controllers\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

// ─── Public QR ordering (no account needed) ──────────────────
Route::middleware(['throttle:120,1,public'])->group(function () {
    Route::get('/public/plans', [PublicPlanController::class, 'index']);
    Route::get('/public/shop-code', [ShopCodeController::class, 'available'])->middleware('throttle:60,1,shop-code');
    Route::get('/public/shop/{initial}', [PublicShopController::class, 'getShop']);
    Route::get('/public/shop/{initial}/products', [PublicShopController::class, 'getProducts']);
    Route::get('/public/shop/{initial}/tables/{token}', [PublicShopController::class, 'getTable']);
    Route::post('/public/shop/{initial}/vouchers/check', [PublicShopController::class, 'checkVoucher'])->middleware('throttle:20,1,vouchers');
    Route::get('/public/shop/{initial}/pickup-slots', [PublicShopController::class, 'getPickupSlots']);
    Route::get('/public/orders/{orderId}', [PublicShopController::class, 'getOrderStatus']);
    Route::post('/public/orders', [PublicShopController::class, 'storeOrder'])->middleware('throttle:20,1,orders');
});

// Billplz: the server callback and the customer's return (signed with the shop's X Signature key).
Route::post('/payments/billplz/{payment}/callback', [PaymentWebhookController::class, 'callback'])->middleware('throttle:60,1,billplz-callback');
Route::get('/payments/billplz/{payment}/return', [PaymentWebhookController::class, 'return'])->middleware('throttle:60,1,billplz-return');
