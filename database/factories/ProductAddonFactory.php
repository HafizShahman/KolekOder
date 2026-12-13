<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductAddon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductAddon>
 */
class ProductAddonFactory extends Factory
{
    protected $model = ProductAddon::class;

    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'name' => fake()->randomElement(['Extra shot', 'Oat milk', 'Syrup']),
            'price' => 1.50,
        ];
    }
}
