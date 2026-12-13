<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ProductPolicy
{
    public function update(User $user, Product $product): Response
    {
        return $user->shop?->id === $product->shop_id
            ? Response::allow()
            : Response::deny('Unauthorized');
    }

    public function delete(User $user, Product $product): Response
    {
        return $this->update($user, $product);
    }
}
