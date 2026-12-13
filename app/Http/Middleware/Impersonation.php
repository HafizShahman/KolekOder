<?php

namespace App\Http\Middleware;

use App\Domain\Audit\Audit;
use App\Domain\Audit\Impersonation as Impersonations;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * "View as shop": a platform admin signed in with an impersonation token.
 * Everything done is logged under the admin's name; the shop user's own
 * sign-in details (email, password) cannot be changed this way.
 */
class Impersonation
{
    private const BLOCKED = ['api/shop/settings/user', 'api/v1/shop/settings/user', 'api/shop/settings/password', 'api/v1/shop/settings/password'];

    public function __construct(private Audit $audit, private Impersonations $impersonations) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->bearerToken()) {
            return $next($request);
        }

        $admin = $this->impersonations->adminFor(Auth::guard('sanctum')->user());
        if ($admin) {
            $this->audit->impersonatedBy($admin);
            if (! $request->isMethodSafe() && in_array($request->path(), self::BLOCKED, true)) {
                return response()->json(['message' => "You are viewing as this shop. Its owner's sign-in details can't be changed here."], 403);
            }
        }

        return $next($request);
    }
}
