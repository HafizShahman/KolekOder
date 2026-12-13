<?php

use App\Http\Controllers\Customer\DashboardController;
use App\Http\Controllers\Customer\FavoriteOrderController;
use App\Http\Controllers\Customer\GuestClaimController;
use App\Http\Controllers\Customer\OrderController;
use App\Http\Controllers\Customer\ProfileController;
use App\Http\Controllers\Customer\RedemptionController;
use Illuminate\Support\Facades\Route;

// ─── Customer ────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'role:customer'])->prefix('customer')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'apiIndex']);

    Route::get('orders', [OrderController::class, 'apiIndex']);
    Route::get('orders/{order}', [OrderController::class, 'apiShow']);
    Route::get('rewards', [DashboardController::class, 'apiRewards']);

    Route::get('profile', [ProfileController::class, 'apiShow']);
    Route::put('profile', [ProfileController::class, 'apiUpdate']);
    Route::put('profile/password', [ProfileController::class, 'apiUpdatePassword']);

    Route::get('favorites', [FavoriteOrderController::class, 'apiIndex']);
    Route::post('favorites', [FavoriteOrderController::class, 'apiStore']);
    Route::delete('favorites/{favorite}', [FavoriteOrderController::class, 'apiDestroy']);

    Route::get('redemptions', [RedemptionController::class, 'apiIndex']);
    Route::get('redemptions/active', [RedemptionController::class, 'apiActive']);
    Route::post('redemptions', [RedemptionController::class, 'apiCreate']);
    Route::delete('redemptions/{redemption}', [RedemptionController::class, 'apiCancel']);
    Route::post('claim-order', [GuestClaimController::class, 'apiClaim']);
});
