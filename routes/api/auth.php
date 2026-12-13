<?php

use App\Domain\Audit\Impersonation;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\InviteController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// ─── Sign in / sign up / password reset ──────────────────────
Route::middleware(['throttle:10,1,auth'])->group(function () {
    Route::post('/login', [LoginController::class, 'apiLogin']);
    Route::post('/register', [RegisterController::class, 'apiRegister']);
});
Route::post('/logout', [LoginController::class, 'apiLogout'])->middleware('auth:sanctum');

Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])
    ->middleware('throttle:5,1,forgot');
Route::post('/reset-password', [ResetPasswordController::class, 'reset'])
    ->middleware('throttle:5,1,reset');

// Staff invite links.
Route::middleware(['throttle:20,1,invites'])->group(function () {
    Route::get('/invites/{token}', [InviteController::class, 'show']);
    Route::post('/invites/{token}/accept', [InviteController::class, 'accept']);
});

Route::get('/user', fn (Request $request) => response()->json([
    'user' => new UserResource($request->user()),
]))->middleware('auth:sanctum');

// "View as shop": end it and go back to the admin account.
Route::post('/impersonate/stop', function (Request $request, Impersonation $impersonation) {
    abort_unless($impersonation->stop($request->user()), 422, 'You are not viewing as a shop.');

    return response()->json(['message' => 'Stopped viewing as shop.']);
})->middleware('auth:sanctum');
