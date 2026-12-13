<?php

use App\Http\Controllers\Shop\CatalogController;
use App\Http\Controllers\Shop\CustomerController;
use App\Http\Controllers\Shop\DashboardController;
use App\Http\Controllers\Shop\OrderController;
use App\Http\Controllers\Shop\RedemptionController;
use App\Http\Controllers\Shop\SettingController;
use Illuminate\Support\Facades\Route;

// ─── Shop owner ──────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'role:shop'])->prefix('shop')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'apiIndex']);

    Route::get('orders', [OrderController::class, 'apiIndex']);
    Route::post('orders/archive', [OrderController::class, 'apiArchive']);
    Route::get('orders/archived', [OrderController::class, 'apiArchivedIndex']);
    Route::get('orders/archived/day/{date}', [OrderController::class, 'apiArchivedDayDetail']);
    Route::get('orders/create', [OrderController::class, 'apiCreate']);
    Route::post('orders', [OrderController::class, 'apiStore']);
    Route::get('orders/{order}', [OrderController::class, 'apiShow']);
    Route::patch('/orders/{order}/status', [OrderController::class, 'apiUpdateStatus']);

    Route::get('/customers', [CustomerController::class, 'apiIndex']);
    Route::post('/customers', [CustomerController::class, 'apiStore']);

    Route::get('/settings', [SettingController::class, 'apiIndex']);
    Route::post('/settings', [SettingController::class, 'apiUpdateShop']); // POST: multipart logo/sound upload
    Route::put('/settings/colors', [SettingController::class, 'apiUpdateColor']);
    Route::get('/settings/user', [SettingController::class, 'apiUserSettings']);
    Route::put('/settings/user', [SettingController::class, 'apiUpdateUser']);
    Route::put('/settings/password', [SettingController::class, 'apiUpdatePassword']);

    Route::get('/settings/products', [SettingController::class, 'apiProducts']);
    Route::put('/settings/products/reorder', [SettingController::class, 'apiUpdateProductsOrder']);
    Route::post('/settings/products', [SettingController::class, 'apiStoreProduct']);
    Route::put('/settings/products/{product}', [SettingController::class, 'apiUpdateProduct']);
    Route::patch('/settings/products/{product}/toggle', [SettingController::class, 'apiToggleProduct']);
    Route::delete('/settings/products/{product}', [SettingController::class, 'apiDestroyProduct']);
    Route::patch('/settings/products/{product}/stock', [CatalogController::class, 'updateStock']);
    Route::patch('/settings/products/{product}/variants/{variant}/sold-out', [CatalogController::class, 'updateVariantSoldOut']);

    Route::get('/settings/categories', [CatalogController::class, 'categories']);
    Route::post('/settings/categories', [CatalogController::class, 'storeCategory']);
    Route::put('/settings/categories/reorder', [CatalogController::class, 'reorderCategories']);
    Route::put('/settings/categories/{category}', [CatalogController::class, 'updateCategory']);
    Route::delete('/settings/categories/{category}', [CatalogController::class, 'destroyCategory']);

    Route::get('/stock/low', [CatalogController::class, 'lowStock']);

    Route::get('/redemptions', [RedemptionController::class, 'apiIndex']);
    Route::post('/redemptions/verify', [RedemptionController::class, 'apiVerify']);
    Route::post('/redemptions/apply', [RedemptionController::class, 'apiApply']);
});
