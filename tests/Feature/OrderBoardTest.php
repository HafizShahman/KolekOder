<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Shop;
use App\Models\ShopStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderBoardTest extends TestCase
{
    use RefreshDatabase;

    public function test_board_lists_orders_in_play_and_average_prep_time(): void
    {
        $shop = Shop::factory()->create();
        Order::factory()->for($shop)->create(['status' => 'pending']);
        Order::factory()->for($shop)->create(['status' => 'preparing']);
        Order::factory()->for($shop)->create(['status' => 'ready', 'preparing_at' => now()->subMinutes(10), 'ready_at' => now()->subMinutes(4)]);
        Order::factory()->for($shop)->create(['status' => 'completed']);
        Order::factory()->for($shop)->create(['status' => 'pending', 'is_archived' => true]);
        Order::factory()->create(['status' => 'pending']); // another shop

        $kitchen = ShopStaff::factory()->for($shop)->role('kitchen')->create();
        Sanctum::actingAs($kitchen->user);

        $this->getJson('/api/v1/shop/orders/board')
            ->assertOk()
            ->assertJsonCount(3, 'orders')
            ->assertJsonPath('avg_prep_seconds', 360);
    }

    public function test_order_search_matches_customer_phone_and_qr_name(): void
    {
        $shop = Shop::factory()->create();
        $customer = Customer::factory()->for($shop)->create(['name' => 'Aina', 'phone' => '0123456789']);
        Order::factory()->for($shop)->create(['customer_id' => $customer->id]);
        Order::factory()->for($shop)->create(['notes' => 'Public Order: Nurul (0199998888)']);
        Order::factory()->for($shop)->create();

        Sanctum::actingAs($shop->user);

        $this->getJson('/api/v1/shop/orders?search=3456')->assertOk()->assertJsonCount(1, 'orders.data');
        $this->getJson('/api/v1/shop/orders?search=Nurul')->assertOk()->assertJsonCount(1, 'orders.data');
    }
}
