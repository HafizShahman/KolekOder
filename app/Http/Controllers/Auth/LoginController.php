<?php

namespace App\Http\Controllers\Auth;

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
        if (! Auth::attempt($request->validated())) {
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

        return response()->json([
            'message' => 'Login successful',
            'user' => new UserResource($user),
            'token' => $user->createToken('auth_token')->plainTextToken,
        ]);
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
