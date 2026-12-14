<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Accounts\RegistrationService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;

class RegisterController extends Controller
{
    public function __construct()
    {
        $this->middleware('guest');
    }

    public function apiRegister(RegisterRequest $request, RegistrationService $registration)
    {
        $user = $request->isShop()
            ? $registration->registerShop(
                $request->validated('name'),
                $request->validated('email'),
                $request->validated('password'),
                $request->validated('shop_name'),
                $request->validated('initial'),
                $request->validated('phone'),
                $request->validated('business_type'),
                $request->validated('plan'),
            )->user
            : $registration->registerCustomer(
                $request->validated('name'),
                $request->validated('email'),
                $request->validated('password'),
                $request->validated('phone'),
            );

        // Authenticate the user directly
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'Registration successful',
            'user' => new UserResource($user),
            'token' => $token,
        ], 201);
    }
}
