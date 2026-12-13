<?php

namespace App\Http\Middleware;

use App\Domain\Billing\SubscriptionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * A suspended shop (plan unpaid past the grace days) can only reach billing
 * and its own account until it pays. 402 with code subscription_suspended.
 */
class EnsureSubscriptionActive
{
    private const ALWAYS = ['shop/billing*', 'shop/settings/user', 'shop/settings/password'];

    /** Read-only, so the app can still show the shop's name and logo. */
    private const READ = ['shop/settings'];

    public function __construct(private SubscriptionService $subscriptions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $shop = $request->user()?->shop;
        $path = preg_replace('#^api/(v1/)?#', '', $request->path());

        $allowed = collect(self::ALWAYS)->contains(fn ($p) => Str::is($p, $path))
            || ($request->isMethod('GET') && in_array($path, self::READ, true));

        if ($shop && ! $allowed && ! $this->subscriptions->state($shop)->usable()) {
            return response()->json([
                'message' => 'Your KolekOder plan is unpaid. Pay the open invoice in Billing to carry on.',
                'code' => 'subscription_suspended',
            ], 402);
        }

        return $next($request);
    }
}
