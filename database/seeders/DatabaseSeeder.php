<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\Shop;
use App\Models\ShopStaff;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // Create System Owner
        User::create([
            'name' => 'System Admin',
            'email' => 'admin@kolekoder.com',
            'password' => Hash::make('password'),
            'role' => 'system_owner',
        ]);

        // Create a sample shop owner
        $shopUser = User::create([
            'name' => 'Shop Owner',
            'email' => 'shop@kolekoder.com',
            'password' => Hash::make('password'),
            'role' => 'shop',
        ]);

        $shop = Shop::create([
            'user_id' => $shopUser->id,
            'shop_name' => 'Demo Coffee',
            'shop_address' => 'Jalan Demo, 12345',
            'initial' => 'demo',
            'is_active' => true,
        ]);
        // On Pro with its trial running, as a new sign-up would be. A paid plan
        // with no trial and no payment counts as unpaid and locks the shop.
        $pro = Plan::where('slug', 'pro')->first();
        $shop->forceFill(['plan_id' => $pro?->id, 'trial_ends_at' => $pro ? today()->addDays($pro->trial_days ?: 14) : null, 'onboarded_at' => now()])->save();

        // This seeder runs without model events, so add the owner membership here.
        ShopStaff::create(['shop_id' => $shop->id, 'user_id' => $shopUser->id, 'role' => 'owner', 'status' => ShopStaff::ACTIVE, 'joined_at' => now()]);

        // Demo staff: a cashier and a kitchen account (password "password").
        foreach (['cashier' => 'Demo Cashier', 'kitchen' => 'Demo Kitchen'] as $role => $name) {
            $staff = User::create([
                'name' => $name,
                'email' => "{$role}@kolekoder.com",
                'password' => Hash::make('password'),
                'role' => 'shop',
            ]);
            ShopStaff::create(['shop_id' => $shop->id, 'user_id' => $staff->id, 'role' => $role, 'status' => ShopStaff::ACTIVE, 'joined_at' => now()]);
        }

        // Create a sample customer
        User::create([
            'name' => 'Test Customer',
            'email' => 'customer@kolekoder.com',
            'password' => Hash::make('password'),
            'role' => 'customer',
        ]);
    }
}
