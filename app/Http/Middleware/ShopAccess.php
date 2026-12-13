<?php

namespace App\Http\Middleware;

use App\Domain\Staff\ShopPermission;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * shop.can           → the user must be an active member of a shop.
 * shop.can:redeem    → ...and their role must allow that permission.
 */
class ShopAccess
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $membership = $request->user()?->membership;

        if (! $membership || ! $membership->isActive() || ! $request->user()->shop) {
            return response()->json(['message' => 'Your access to this shop is turned off.'], 403);
        }

        foreach ($permissions as $permission) {
            if (! $membership->can(ShopPermission::from($permission))) {
                return response()->json(['message' => 'Your role does not allow this.'], 403);
            }
        }

        return $next($request);
    }
}
