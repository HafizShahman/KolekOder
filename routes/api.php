<?php

use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

/*
| The API lives in routes/api/{public,auth,shop,customer,admin}.php.
|
| /api/v1/...  versioned API: what the redesigned frontend calls.
| /api/...     the same routes, unversioned, for the live frontend.
|              Remove this block once the frontend has switched to v1.
*/

$groups = ['public', 'auth', 'shop', 'customer', 'admin'];

Route::prefix('v1')->name('v1.')->group(function () use ($groups) {
    foreach ($groups as $group) {
        require __DIR__."/api/{$group}.php";
    }
});

// Legacy, unversioned
Route::group([], function () use ($groups) {
    foreach ($groups as $group) {
        require __DIR__."/api/{$group}.php";
    }
});

// Broadcasting auth for private channels with Sanctum tokens (/api/broadcasting/auth)
Broadcast::routes(['middleware' => ['auth:sanctum']]);
