<?php

use App\Http\Middleware\EnsurePlanAllows;
use App\Http\Middleware\EnsureSubscriptionActive;
use App\Http\Middleware\Impersonation;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ShopAccess;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        channels: __DIR__.'/../routes/channels.php',
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // There are no server-rendered sign-in pages; guests belong in the app.
        $middleware->redirectGuestsTo(fn () => rtrim(config('app.frontend_url'), '/').'/login');

        $middleware->append(SecurityHeaders::class);
        $middleware->api(append: [Impersonation::class]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'shop.can' => ShopAccess::class,
            'subscribed' => EnsureSubscriptionActive::class,
            'plan' => EnsurePlanAllows::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Integration::handles($exceptions);

        // The API always answers in JSON, even without an Accept header.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        // Policy denials on the API answer with just their message, the same
        // shape the controllers returned before policies were introduced.
        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => $e->getMessage() ?: 'Forbidden'], 403);
            }
        });
    })->create();
