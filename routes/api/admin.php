<?php

use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\PlanController;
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

    Route::post('/recalculate-points', [DashboardController::class, 'apiRecalculatePoints']);
});
