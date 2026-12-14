<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Staff\StaffService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AcceptInviteRequest;
use App\Http\Resources\UserResource;

/** Staff invite links: look up, then accept (set name + password, sign in). */
class InviteController extends Controller
{
    public function __construct(private StaffService $staff) {}

    public function show(string $token)
    {
        $member = $this->staff->findInvite($token);
        abort_unless($member, 404, 'This invite link has expired or was already used.');

        return response()->json([
            'invite' => [
                'shop_name' => $member->shop->shop_name,
                'role' => $member->role->value,
                'role_label' => $member->role->label(),
                'name' => $member->user->name,
                'email' => $member->user->email,
            ],
        ]);
    }

    public function accept(AcceptInviteRequest $request, string $token)
    {
        $member = $this->staff->findInvite($token);
        abort_unless($member, 404, 'This invite link has expired or was already used.');

        $user = $this->staff->acceptInvite($member, $request->validated('name'), $request->validated('password'));

        return response()->json([
            'message' => "Welcome to {$member->shop->shop_name}!",
            'user' => new UserResource($user),
            'token' => $user->createToken('auth_token')->plainTextToken,
        ]);
    }
}
