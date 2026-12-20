<?php

use App\Http\Controllers\Auth\ResetPasswordController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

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

/*
| Logos and product photos live on the public disk. The web server normally
| serves them itself; this only answers when it cannot (e.g. a host whose web
| root is not this app's public folder), so the images still load.
*/
Route::get('storage/{path}', function (string $path) {
    $disk = Storage::disk('public');
    abort_unless(preg_match('#^(shop-logos|product-images|duitnow-qr)/[A-Za-z0-9._-]+$#', $path) && $disk->exists($path), 404);

    return $disk->response($path, null, ['Cache-Control' => 'public, max-age=31536000, immutable']);
})->where('path', '.*');
