<?php

namespace App\Policies;

use App\Domain\Staff\ShopPermission;
use App\Models\ShopStaff;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ShopStaffPolicy
{
    /** Owners manage staff of their own shop. */
    public function update(User $user, ShopStaff $member): Response
    {
        return $user->shop?->id === $member->shop_id && $user->canInShop(ShopPermission::ManageShop)
            ? Response::allow()
            : Response::deny('Unauthorized');
    }
}
