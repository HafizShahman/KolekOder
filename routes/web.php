<?php

use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Customer\FavoriteOrderController;
use App\Http\Controllers\Shop\CustomerController;
use App\Http\Controllers\Shop\DashboardController;
use App\Http\Controllers\Shop\OrderController;
use App\Http\Controllers\Shop\SettingController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (Auth::check()) {
        return match (Auth::user()->role) {
            'shop' => redirect()->route('shop.dashboard'),
            'customer' => redirect()->route('customer.dashboard'),
            'system_owner' => redirect()->route('admin.dashboard'),
            default => redirect()->route('login'),
        };
    }

    return view('welcome');
});

Auth::routes();

Route::get('/home', function () {
    if (Auth::check()) {
        return match (Auth::user()->role) {
            'shop' => redirect()->route('shop.dashboard'),
            'customer' => redirect()->route('customer.dashboard'),
            'system_owner' => redirect()->route('admin.dashboard'),
            default => redirect()->route('login'),
        };
    }

    return redirect()->route('login');
})->name('home');

// ─── Shop Routes ─────────────────────────────────────────────
Route::middleware(['auth', 'role:shop'])->prefix('shop')->name('shop.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/create', [OrderController::class, 'create'])->name('orders.create');
    Route::post('orders', [OrderController::class, 'store'])->name('orders.store');
    Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::patch('orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.update-status');

    Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');

    Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
    Route::put('settings/shop', [SettingController::class, 'updateShop'])->name('settings.update-shop');
    Route::put('settings/color', [SettingController::class, 'updateColor'])->name('settings.update-color');
    Route::get('settings/products', [SettingController::class, 'products'])->name('settings.products');
    Route::post('settings/products', [SettingController::class, 'storeProduct'])->name('settings.store-product');
    Route::patch('settings/products/{product}/toggle', [SettingController::class, 'toggleProduct'])->name('settings.toggle-product');
    Route::delete('settings/products/{product}', [SettingController::class, 'destroyProduct'])->name('settings.destroy-product');
    Route::get('settings/user', [SettingController::class, 'userSettings'])->name('settings.user');
    Route::put('settings/user', [SettingController::class, 'updateUser'])->name('settings.update-user');
});

// ─── Customer Routes ─────────────────────────────────────────
Route::middleware(['auth', 'role:customer'])->prefix('customer')->name('customer.')->group(function () {
    Route::get('/', [App\Http\Controllers\Customer\DashboardController::class, 'index'])->name('dashboard');

    Route::get('orders', [App\Http\Controllers\Customer\OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/{order}', [App\Http\Controllers\Customer\OrderController::class, 'show'])->name('orders.show');

    Route::get('favorites', [FavoriteOrderController::class, 'index'])->name('favorites.index');
    Route::delete('favorites/{favoriteOrder}', [FavoriteOrderController::class, 'destroy'])->name('favorites.destroy');

    Route::get('settings', [App\Http\Controllers\Customer\SettingController::class, 'index'])->name('settings.index');
    Route::put('settings', [App\Http\Controllers\Customer\SettingController::class, 'update'])->name('settings.update');
});

// ─── System Owner (Admin) Routes ─────────────────────────────
Route::middleware(['auth', 'role:system_owner'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [App\Http\Controllers\Admin\DashboardController::class, 'index'])->name('dashboard');

    Route::get('tenants', [TenantController::class, 'index'])->name('tenants.index');
    Route::get('tenants/{shop}', [TenantController::class, 'show'])->name('tenants.show');
    Route::patch('tenants/{shop}/toggle', [TenantController::class, 'toggleStatus'])->name('tenants.toggle');
});
