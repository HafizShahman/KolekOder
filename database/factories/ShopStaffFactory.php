<?php

namespace Database\Factories;

use App\Models\Shop;
use App\Models\ShopStaff;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShopStaff>
 */
class ShopStaffFactory extends Factory
{
    protected $model = ShopStaff::class;

    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'user_id' => User::factory()->state(['role' => 'shop']),
            'role' => 'cashier',
            'status' => ShopStaff::ACTIVE,
            'joined_at' => now(),
        ];
    }

    public function role(string $role): static
    {
        return $this->state(fn () => ['role' => $role]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['status' => ShopStaff::INACTIVE]);
    }
}
