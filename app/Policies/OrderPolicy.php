<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class OrderPolicy
{
    /** The shop that owns the order, or the customer who placed it. */
    public function view(User $user, Order $order): Response
    {
        $allowed = match ($user->role) {
            'shop' => $user->shop?->id === $order->shop_id,
            'customer' => $order->customer_id !== null
                && Customer::whereKey($order->customer_id)->where('user_id', $user->id)->exists(),
            default => false,
        };

        return $allowed ? Response::allow() : Response::deny('Unauthorized Access');
    }

    /** Only the owning shop can change an order. */
    public function update(User $user, Order $order): Response
    {
        return $user->shop?->id === $order->shop_id
            ? Response::allow()
            : Response::deny('Unauthorized Access');
    }
}
