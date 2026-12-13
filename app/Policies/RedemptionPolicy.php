<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\Redemption;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class RedemptionPolicy
{
    /** The shop it belongs to, or the customer who owns it. */
    public function view(User $user, Redemption $redemption): Response
    {
        $allowed = match ($user->role) {
            'shop' => $user->shop?->id === $redemption->shop_id,
            'customer' => Customer::whereKey($redemption->customer_id)->where('user_id', $user->id)->exists(),
            default => false,
        };

        return $allowed ? Response::allow() : Response::deny('Unauthorized Access');
    }

    /** Only the shop that issued the reward can mark it used. */
    public function apply(User $user, Redemption $redemption): Response
    {
        return $user->shop?->id === $redemption->shop_id
            ? Response::allow()
            : Response::deny('Invalid or expired redemption code.');
    }

    /** The customer can withdraw their own code while it is still pending. */
    public function cancel(User $user, Redemption $redemption): Response
    {
        $owns = $user->role === 'customer'
            && Customer::whereKey($redemption->customer_id)->where('user_id', $user->id)->exists();

        return $owns ? Response::allow() : Response::deny('Unauthorized Access');
    }
}
