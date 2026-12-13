<?php

namespace App\Policies;

use App\Models\ShopTable;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ShopTablePolicy
{
    public function update(User $user, ShopTable $table): Response
    {
        return $user->shop?->id === $table->shop_id ? Response::allow() : Response::deny('Unauthorized');
    }
}
