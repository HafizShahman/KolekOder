<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopStaff;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Findings from the Phase 6 penetration test, kept fixed. */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_responses_carry_security_headers(): void
    {
        $this->getJson('/api/v1/public/plans')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('X-Powered-By');
    }

    public function test_a_guest_order_cannot_ask_for_absurd_quantities(): void
    {
        $shop = Shop::factory()->create();
        $product = Product::factory()->for($shop)->create();
        $order = fn (int $qty) => ['shop_id' => $shop->id, 'items' => [['product_id' => $product->id, 'quantity' => $qty]], 'customer_name' => 'A'];

        $this->postJson('/api/v1/public/orders', $order(100000))->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity');
        $this->postJson('/api/v1/public/orders', $order(99))->assertOk();
    }

    public function test_private_channels_admit_only_their_own_shop_and_customer(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => '1',
        ]);
        $this->app->make(BroadcastManager::class)->forgetDrivers();
        require base_path('routes/channels.php');

        $shopA = Shop::factory()->create();
        $shopB = Shop::factory()->create();
        $kitchenA = ShopStaff::factory()->for($shopA)->role('kitchen')->create()->user;
        $customer = User::factory()->create(['role' => 'customer']);
        $auth = fn (string $channel) => $this->post('/api/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => $channel], ['Accept' => 'application/json']);

        Sanctum::actingAs($shopA->user);
        $auth("private-shop.{$shopA->id}")->assertOk();
        $auth("private-shop.{$shopB->id}")->assertForbidden();
        $auth("private-customer.{$customer->id}")->assertForbidden();

        Sanctum::actingAs($kitchenA);
        $auth("private-shop.{$shopA->id}")->assertOk();
        $auth("private-shop.{$shopB->id}")->assertForbidden();

        Sanctum::actingAs($customer);
        $auth("private-customer.{$customer->id}")->assertOk();
        $auth("private-customer.{$shopA->user->id}")->assertForbidden();
        $auth("private-shop.{$shopA->id}")->assertForbidden();
    }
}
