<?php

namespace Database\Factories;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Shop>
 */
class ShopFactory extends Factory
{
    protected $model = Shop::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state(['role' => 'shop']),
            'shop_name' => fake()->company(),
            'initial' => strtoupper(Str::random(4)),
            'shop_address' => fake()->address(),
            'color_setting' => ['primary' => '#18181b', 'secondary' => null, 'theme' => 'light'],
            'day_start_time' => '00:00',
            'is_active' => true,
            'redemption_threshold' => 10,
            'redemption_reward' => 'Free drink',
            'operation_hours' => null,
        ];
    }

    /** A shop whose operation hours mark every day as closed. */
    public function closed(): static
    {
        return $this->state(fn () => [
            'operation_hours' => collect(range(0, 6))
                ->map(fn ($d) => ['day' => $d, 'is_closed' => true, 'start_time' => '09:00', 'end_time' => '17:00'])
                ->all(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
