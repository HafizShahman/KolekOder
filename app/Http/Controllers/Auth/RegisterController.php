<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Accounts\RegistrationService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class RegisterController extends Controller
{
    use RegistersUsers;

    protected $redirectTo = '/home';

    public function __construct()
    {
        $this->middleware('guest');
    }

    protected function validator(array $data)
    {
        return Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
    }

    protected function create(array $data)
    {
        return DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'role' => 'customer',
            ]);

            return $user;
        });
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
            )->user
            : $registration->registerCustomer(
                $request->validated('name'),
                $request->validated('email'),
                $request->validated('password'),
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
