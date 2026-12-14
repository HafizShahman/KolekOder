<?php

namespace Database\Factories;

use App\Models\Shop;
use App\Models\ShopSubscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShopSubscription>
 */
class ShopSubscriptionFactory extends Factory
{
    protected $model = ShopSubscription::class;

    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'amount' => 50,
            'payment_date' => now()->toDateString(),
            'valid_until' => now()->addMonth()->toDateString(),
            'status' => 'active',
            'notes' => null,
        ];
    }
}
