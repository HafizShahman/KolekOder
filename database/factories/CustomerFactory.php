<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'user_id' => null,
            'name' => fake()->name(),
            'phone' => fake()->numerify('01########'),
            'notes' => null,
            'collect_points' => 0,
        ];
    }
}
