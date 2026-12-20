<?php

use App\Http\Controllers\Shop\BillingController;
use App\Http\Controllers\Shop\CatalogController;
use App\Http\Controllers\Shop\CustomerController;
use App\Http\Controllers\Shop\DashboardController;
use App\Http\Controllers\Shop\InsightsController;
use App\Http\Controllers\Shop\LoyaltyController;
use App\Http\Controllers\Shop\OnboardingController;
use App\Http\Controllers\Shop\OrderController;
use App\Http\Controllers\Shop\OrderingController;
use App\Http\Controllers\Shop\PaymentSettingsController;
use App\Http\Controllers\Shop\RedemptionController;
use App\Http\Controllers\Shop\SettingController;
use App\Http\Controllers\Shop\StaffController;
use Illuminate\Support\Facades\Route;

// ─── Shop owner and staff ────────────────────────────────────
// shop.can: active member of the shop; shop.can:<permission>: role allows it.
Route::middleware(['auth:sanctum', 'role:shop', 'shop.can', 'subscribed'])->prefix('shop')->group(function () {
    Route::get('/billing/status', [BillingController::class, 'status']);
    Route::get('/dashboard', [DashboardController::class, 'apiIndex']);
    Route::get('/overview', [DashboardController::class, 'overview']);
    Route::get('/settings', [SettingController::class, 'apiIndex']);
    Route::get('/settings/user', [SettingController::class, 'apiUserSettings']);
    Route::put('/settings/user', [SettingController::class, 'apiUpdateUser']);
    Route::put('/settings/password', [SettingController::class, 'apiUpdatePassword']);
    Route::get('/stock/low', [CatalogController::class, 'lowStock']);

    Route::middleware('shop.can:take_orders')->group(function () {
        Route::get('orders', [OrderController::class, 'apiIndex']);
        Route::post('orders/archive', [OrderController::class, 'apiArchive']);
        Route::get('orders/archived', [OrderController::class, 'apiArchivedIndex']);
        Route::get('orders/archived/day/{date}', [OrderController::class, 'apiArchivedDayDetail']);
        Route::get('orders/board', [OrderController::class, 'board'])->middleware('plan:kds');
        Route::get('orders/create', [OrderController::class, 'apiCreate']);
        Route::post('orders', [OrderController::class, 'apiStore']);
        Route::post('vouchers/check', [LoyaltyController::class, 'checkVoucher']);
        Route::get('orders/{order}', [OrderController::class, 'apiShow']);
        Route::patch('/orders/{order}/status', [OrderController::class, 'apiUpdateStatus']);

        Route::get('/settings/ordering', [OrderingController::class, 'show']);
        Route::get('/customers', [CustomerController::class, 'apiIndex']);
        Route::post('/customers', [CustomerController::class, 'apiStore']);
        Route::get('/customers/export', [CustomerController::class, 'export'])->middleware('shop.can:view_insights');
        Route::get('/insights', [InsightsController::class, 'show'])->middleware('shop.can:view_insights');
        Route::get('/insights/export', [InsightsController::class, 'export'])->middleware('shop.can:view_insights');
        Route::get('/customers/{customer}', [CustomerController::class, 'show']);
        Route::put('/customers/{customer}', [CustomerController::class, 'update']);
        Route::post('/customers/{customer}/adjust', [CustomerController::class, 'adjust'])->middleware('shop.can:adjust_stamps');
    });

    // Sold-out switches are open to every role that can mark items sold out;
    // stock counts need manage_catalog (checked in UpdateStockRequest).
    Route::middleware('shop.can:mark_sold_out')->group(function () {
        Route::get('/settings/products', [SettingController::class, 'apiProducts']);
        Route::get('/settings/categories', [CatalogController::class, 'categories']);
        Route::patch('/settings/products/{product}/stock', [CatalogController::class, 'updateStock']);
        Route::patch('/settings/products/{product}/variants/{variant}/sold-out', [CatalogController::class, 'updateVariantSoldOut']);
    });

    Route::middleware('shop.can:manage_catalog')->group(function () {
        Route::put('/settings/products/reorder', [SettingController::class, 'apiUpdateProductsOrder']);
        Route::post('/settings/products', [SettingController::class, 'apiStoreProduct']);
        Route::put('/settings/products/{product}', [SettingController::class, 'apiUpdateProduct']);
        Route::patch('/settings/products/{product}/toggle', [SettingController::class, 'apiToggleProduct']);
        Route::delete('/settings/products/{product}', [SettingController::class, 'apiDestroyProduct']);

        Route::post('/settings/categories', [CatalogController::class, 'storeCategory']);
        Route::put('/settings/categories/reorder', [CatalogController::class, 'reorderCategories']);
        Route::put('/settings/categories/{category}', [CatalogController::class, 'updateCategory']);
        Route::delete('/settings/categories/{category}', [CatalogController::class, 'destroyCategory']);
    });

    Route::middleware('shop.can:redeem')->group(function () {
        Route::get('/redemptions', [RedemptionController::class, 'apiIndex']);
        Route::post('/redemptions/verify', [RedemptionController::class, 'apiVerify']);
        Route::post('/redemptions/apply', [RedemptionController::class, 'apiApply']);
    });

    Route::middleware('shop.can:manage_loyalty')->group(function () {
        Route::get('/loyalty', [LoyaltyController::class, 'show']);
        Route::put('/loyalty/reward', [LoyaltyController::class, 'updateReward']);
        Route::put('/loyalty/tiers', [LoyaltyController::class, 'updateTiers'])->middleware('plan:customer_tiers');
        Route::post('/promos', [LoyaltyController::class, 'storePromo']);
        Route::put('/promos/{promo}', [LoyaltyController::class, 'updatePromo']);
        Route::delete('/promos/{promo}', [LoyaltyController::class, 'destroyPromo']);
    });

    Route::middleware('shop.can:manage_shop')->group(function () {
        Route::post('/onboarding/finish', [OnboardingController::class, 'finish']);
        Route::post('/settings', [SettingController::class, 'apiUpdateShop']); // POST: multipart logo/sound upload
        Route::put('/settings/colors', [SettingController::class, 'apiUpdateColor']);

        Route::put('/settings/ordering', [OrderingController::class, 'update']);
        Route::get('/settings/payments', [PaymentSettingsController::class, 'show']);
        Route::put('/settings/payments', [PaymentSettingsController::class, 'update']);
        Route::post('/settings/payments/qr', [PaymentSettingsController::class, 'uploadQr']);
        Route::delete('/settings/payments/qr', [PaymentSettingsController::class, 'removeQr']);
        Route::post('/settings/tables', [OrderingController::class, 'store'])->middleware('plan:tables');
        Route::put('/settings/tables/{table}', [OrderingController::class, 'updateTable']);
        Route::post('/settings/tables/{table}/rotate', [OrderingController::class, 'rotate']);
        Route::delete('/settings/tables/{table}', [OrderingController::class, 'destroy']);

        Route::get('/billing', [BillingController::class, 'show']);
        Route::put('/billing/plan', [BillingController::class, 'changePlan']);
        Route::post('/billing/invoices/{invoice}/pay', [BillingController::class, 'pay']);

        Route::get('/staff', [StaffController::class, 'index']);
        Route::post('/staff', [StaffController::class, 'store']);
        Route::put('/staff/{member}', [StaffController::class, 'update']);
        Route::post('/staff/{member}/deactivate', [StaffController::class, 'deactivate']);
        Route::post('/staff/{member}/reactivate', [StaffController::class, 'reactivate']);
        Route::post('/staff/{member}/resend', [StaffController::class, 'resend']);
    });
});
