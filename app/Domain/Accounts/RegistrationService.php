<?php

namespace App\Domain\Accounts;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Creating accounts: customers sign themselves up, shops are created by
 * self-registration or by the system owner.
 */
class RegistrationService
{
    public function registerCustomer(string $name, string $email, string $password): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => 'customer',
        ]);
    }

    /** A shop owner account together with its (active) shop. */
    public function registerShop(string $name, string $email, string $password, string $shopName, string $initial): Shop
    {
        return DB::transaction(function () use ($name, $email, $password, $shopName, $initial) {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
                'role' => 'shop',
            ]);

            return Shop::create([
                'user_id' => $user->id,
                'shop_name' => $shopName,
                'initial' => $initial,
                'is_active' => true,
            ]);
        });
    }
}
