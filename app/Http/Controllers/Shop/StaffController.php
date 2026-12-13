<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Staff\ShopRole;
use App\Domain\Staff\StaffService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\InviteStaffRequest;
use App\Http\Requests\Shop\UpdateStaffRequest;
use App\Http\Resources\ShopStaffResource;
use App\Models\ShopStaff;
use Illuminate\Http\Request;

/** Shop › Staff: list, invite, change role, turn access off/on. */
class StaffController extends Controller
{
    public function __construct(private StaffService $staff) {}

    public function index(Request $request)
    {
        $shop = $request->user()->shop;

        return response()->json([
            'staff' => ShopStaffResource::collection($this->staff->forShop($shop)),
            'seats' => ['used' => $this->staff->seatsUsed($shop), 'limit' => $this->staff->seatLimit($shop)],
            'roles' => array_map(fn (ShopRole $r) => ['value' => $r->value, 'label' => $r->label()], ShopRole::assignable()),
            'permissions' => ShopRole::matrix(),
        ]);
    }

    public function store(InviteStaffRequest $request)
    {
        ['member' => $member, 'url' => $url] = $this->staff->invite(
            $request->user()->shop,
            $request->validated('name'),
            $request->validated('email'),
            ShopRole::from($request->validated('role')),
        );

        return response()->json([
            'message' => "Invite sent to {$member->user->email}.",
            'member' => new ShopStaffResource($member),
            'invite_url' => $url,
        ], 201);
    }

    public function update(UpdateStaffRequest $request, ShopStaff $member)
    {
        $member = $this->staff->changeRole($member, ShopRole::from($request->validated('role')));

        return response()->json(['message' => 'Role updated.', 'member' => new ShopStaffResource($member->load('user'))]);
    }

    public function deactivate(ShopStaff $member)
    {
        $this->authorize('update', $member);
        $member = $this->staff->deactivate($member);

        return response()->json(['message' => "{$member->user->name}'s access is off.", 'member' => new ShopStaffResource($member->load('user'))]);
    }

    public function reactivate(ShopStaff $member)
    {
        $this->authorize('update', $member);
        $member = $this->staff->reactivate($member);

        return response()->json(['message' => "{$member->user->name}'s access is back on.", 'member' => new ShopStaffResource($member->load('user'))]);
    }

    public function resend(ShopStaff $member)
    {
        $this->authorize('update', $member);
        $url = $this->staff->resendInvite($member);

        return response()->json(['message' => "Invite sent again to {$member->user->email}.", 'invite_url' => $url]);
    }
}
