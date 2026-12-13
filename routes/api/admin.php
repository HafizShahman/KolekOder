<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\SubscriptionController;
use App\Http\Controllers\Admin\TenantController;
use Illuminate\Support\Facades\Route;

// ─── System owner (platform admin) ───────────────────────────
Route::middleware(['auth:sanctum', 'role:system_owner'])->prefix('admin')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'apiIndex']);

    Route::get('/tenants', [TenantController::class, 'apiIndex']);
    Route::post('/tenants', [TenantController::class, 'apiCreate']);
    Route::get('/tenants/{shop}', [TenantController::class, 'apiShow']);
    Route::patch('/tenants/{shop}/toggle', [TenantController::class, 'apiToggleStatus']);

    Route::get('/tenants/{shop}/subscriptions', [SubscriptionController::class, 'apiIndex']);
    Route::post('/tenants/{shop}/subscriptions', [SubscriptionController::class, 'apiStore']);

    Route::post('/recalculate-points', [DashboardController::class, 'apiRecalculatePoints']);
});
