<?php

namespace App\Domain\Accounts;

use App\Domain\Billing\SubscriptionService;
use App\Domain\Notifications\ClientEmailService;
use App\Models\Plan;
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
    public function registerCustomer(string $name, string $email, string $password, ?string $phone = null): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => 'customer',
            'phone' => $phone,
        ]);
    }

    /**
     * A shop owner account together with its (active) shop. A plan picked on
     * the pricing page starts its trial straight away.
     */
    public function registerShop(string $name, string $email, string $password, string $shopName, string $initial, ?string $phone = null, ?string $businessType = null, ?string $planSlug = null): Shop
    {
        $shop = DB::transaction(function () use ($name, $email, $password, $shopName, $initial, $phone, $businessType) {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
                'role' => 'shop',
                'phone' => $phone,
            ]);

            return Shop::create([
                'user_id' => $user->id,
                'shop_name' => $shopName,
                'initial' => $initial,
                'phone' => $phone,
                'business_type' => $businessType,
                'is_active' => true,
            ]);
        });

        if ($planSlug && ($plan = Plan::where('slug', $planSlug)->where('is_active', true)->first())) {
            $shop = app(SubscriptionService::class)->changePlan($shop, $plan);
        }

        app(ClientEmailService::class)->welcomeNewShop($shop);

        return $shop;
    }
}
