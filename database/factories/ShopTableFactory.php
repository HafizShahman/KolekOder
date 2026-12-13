<?php

namespace Database\Factories;

use App\Models\Shop;
use App\Models\ShopTable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShopTable>
 */
class ShopTableFactory extends Factory
{
    protected $model = ShopTable::class;

    public function definition(): array
    {
        return [
            'shop_id' => Shop::factory(),
            'label' => 'T'.fake()->unique()->numberBetween(1, 999),
            'is_active' => true,
        ];
    }
}
