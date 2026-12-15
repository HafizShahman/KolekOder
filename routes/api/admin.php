<?php

use App\Http\Controllers\Admin\AdminAccountController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\PlatformController;
use App\Http\Controllers\Admin\SubscriptionController;
use App\Http\Controllers\Admin\TenantController;
use Illuminate\Support\Facades\Route;

// ─── System owner (platform admin) ───────────────────────────
Route::middleware(['auth:sanctum', 'role:system_owner'])->prefix('admin')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'apiIndex']);

    // Design A screens (the routes above and below stay for the current app).
    Route::get('/overview', [PlatformController::class, 'overview']);
    Route::get('/shops', [PlatformController::class, 'tenants']);
    Route::get('/shops/export', [PlatformController::class, 'export']);
    Route::get('/shops/{shop}', [PlatformController::class, 'show']);
    Route::post('/shops/{shop}/grace', [PlatformController::class, 'extendGrace']);
    Route::post('/shops/{shop}/email', [PlatformController::class, 'sendEmail'])->middleware('throttle:30,1');
    Route::get('/shops/{shop}/emails', [PlatformController::class, 'emails']);
    Route::post('/shops/{shop}/remind', [PlatformController::class, 'remind']);
    Route::put('/shops/{shop}/type', [PlatformController::class, 'setType']);

    Route::get('/tenants', [TenantController::class, 'apiIndex']);
    Route::post('/tenants', [TenantController::class, 'apiCreate']);
    Route::get('/tenants/{shop}', [TenantController::class, 'apiShow']);
    Route::patch('/tenants/{shop}/toggle', [TenantController::class, 'apiToggleStatus']);

    Route::get('/tenants/{shop}/subscriptions', [SubscriptionController::class, 'apiIndex']);
    Route::post('/tenants/{shop}/subscriptions', [SubscriptionController::class, 'apiStore']);
    Route::put('/tenants/{shop}/plan', [SubscriptionController::class, 'changePlan']);
    Route::get('/tenants/{shop}/invoices', [SubscriptionController::class, 'invoices']);
    Route::post('/invoices/{invoice}/paid', [SubscriptionController::class, 'markPaid']);

    Route::get('/plans', [PlanController::class, 'index']);
    Route::post('/plans', [PlanController::class, 'store']);
    Route::put('/plans/reorder', [PlanController::class, 'reorder']);
    Route::put('/plans/{plan}', [PlanController::class, 'update']);
    Route::delete('/plans/{plan}', [PlanController::class, 'destroy']);

    Route::get('/audit', [AuditController::class, 'index']);
    Route::get('/audit/export', [AuditController::class, 'export']);
    Route::post('/tenants/{shop}/impersonate', [AuditController::class, 'impersonate']);

    Route::get('/profile', [AdminAccountController::class, 'profile']);
    Route::put('/profile', [AdminAccountController::class, 'updateProfile']);
    Route::put('/profile/password', [AdminAccountController::class, 'updatePassword']);
    Route::get('/settings', [AdminAccountController::class, 'settings']);
    Route::put('/settings', [AdminAccountController::class, 'updateSettings']);
    Route::post('/settings/test-email', [AdminAccountController::class, 'testEmail'])->middleware('throttle:5,1');

    Route::post('/recalculate-points', [DashboardController::class, 'apiRecalculatePoints']);
});
