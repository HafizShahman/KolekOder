<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CategoryPolicy
{
    public function update(User $user, Category $category): Response
    {
        return $user->shop?->id === $category->shop_id
            ? Response::allow()
            : Response::deny('Unauthorized');
    }

    public function delete(User $user, Category $category): Response
    {
        return $this->update($user, $category);
    }
}
