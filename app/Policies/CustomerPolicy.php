<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CustomerPolicy
{
    /** A shop sees and changes only its own customers. */
    public function view(User $user, Customer $customer): Response
    {
        return $user->shop?->id === $customer->shop_id ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, Customer $customer): Response
    {
        return $this->view($user, $customer);
    }
}
