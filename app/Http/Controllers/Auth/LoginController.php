<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function __construct()
    {
        $this->middleware('guest')->except('apiLogout');
        $this->middleware('auth:sanctum')->only('apiLogout');
    }

    public function apiLogin(LoginRequest $request)
    {
        if (! Auth::attempt($request->only('email', 'password'))) {
            return response()->json([
                'message' => 'The provided credentials do not match our records.',
            ], 401);
        }

        $user = Auth::user();

        // Staff whose access was turned off (or never accepted) cannot sign in.
        if ($user->role === 'shop' && $user->membership && ! $user->membership->isActive()) {
            Auth::guard('web')->logout();

            return response()->json(['message' => 'Your access to this shop is turned off. Ask the owner to turn it back on.'], 403);
        }

        if ($user->role !== 'customer') {
            // shop id without loading the relation, which would change the login payload.
            app(Audit::class)->record('login', $this->device($request->userAgent()), $user->membership?->shop_id, actor: $user);
        }

        return response()->json([
            'message' => 'Login successful',
            'user' => new UserResource($user),
            'token' => $user->createToken('auth_token', ['*'], $request->boolean('remember', true) ? null : now()->addHours(12))->plainTextToken,
        ]);
    }

    /** "Chrome · Android" from the user agent. */
    private function device(?string $agent): string
    {
        $agent = (string) $agent;
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Browser',
        };
        $os = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $os ? "{$browser} · {$os}" : $browser;
    }

    public function apiLogout(Request $request)
    {
        // Revoke the token that was used to authenticate the current request
        $request->user()->currentAccessToken()->delete();

        // Also clear the session when the SPA authenticated with a cookie
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'message' => 'Successfully logged out',
        ]);
    }
}
