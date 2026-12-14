<?php

namespace App\Http\Middleware;

use App\Domain\Billing\PlanLimits;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** plan:kds → the shop's plan must include that feature. 403 with code plan_limit. */
class EnsurePlanAllows
{
    private const NAMES = ['kds' => 'The kitchen display', 'tables' => 'Table ordering', 'customer_tiers' => 'Customer tiers'];

    public function __construct(private PlanLimits $limits) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $shop = $request->user()?->shop;
        if ($shop && ! $this->limits->allows($shop, $feature)) {
            return response()->json([
                'message' => (self::NAMES[$feature] ?? 'This feature').' is not on your plan. Upgrade in Billing.',
                'code' => 'plan_limit',
                'feature' => $feature,
            ], 403);
        }

        return $next($request);
    }
}
