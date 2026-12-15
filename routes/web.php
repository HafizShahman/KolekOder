<?php

use App\Http\Controllers\Auth\ResetPasswordController;
use Illuminate\Support\Facades\Route;

/*
| The app is the React frontend talking to /api. The only web pages left
| are a redirect from / to the app, the password reset form that the reset
| email links to, and the /up health check (registered in bootstrap/app.php).
*/

// People who open the API's address land on the app (FRONTEND_URL).
Route::get('/', function () {
    $app = rtrim((string) config('app.frontend_url'), '/');

    return $app && $app !== rtrim(url('/'), '/')
        ? redirect()->away($app)
        : response()->json(['name' => config('app.name'), 'api' => url('/api/v1')]);
});

Route::get('password/reset/{token}', [ResetPasswordController::class, 'showResetForm'])->name('password.reset');
Route::post('password/reset', [ResetPasswordController::class, 'reset'])->name('password.update');
