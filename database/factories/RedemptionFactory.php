<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Redemption;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Redemption>
 */
class RedemptionFactory extends Factory
{
    protected $model = Redemption::class;

    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'customer_id' => Customer::factory(),
            'points_used' => 10,
            'redemption_code' => strtoupper(fake()->unique()->bothify('??##??')),
            'status' => 'pending',
            'order_id' => null,
            'expires_at' => now()->addMinutes(30),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subMinute()]);
    }
}
