<?php

namespace Tests\Feature\Domain;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Redemption;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PoliciesTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_policy(): void
    {
        $shop = Shop::factory()->create();
        $customerUser = User::factory()->create(['role' => 'customer']);
        $customer = Customer::factory()->create(['shop_id' => $shop->id, 'user_id' => $customerUser->id]);
        $order = Order::factory()->create(['shop_id' => $shop->id, 'customer_id' => $customer->id]);
        $stranger = User::factory()->create(['role' => 'customer']);
        $otherShop = Shop::factory()->create()->user;
        $admin = User::factory()->create(['role' => 'system_owner']);

        $this->assertTrue($shop->user->can('view', $order));
        $this->assertTrue($shop->user->can('update', $order));
        $this->assertTrue($customerUser->can('view', $order));
        $this->assertFalse($customerUser->can('update', $order));
        $this->assertFalse($stranger->can('view', $order));
        $this->assertFalse($otherShop->can('view', $order));
        $this->assertFalse($admin->can('view', $order));
    }

    public function test_product_policy_over_http(): void
    {
        $owner = Shop::factory()->create()->user;
        $foreign = Product::factory()->create();

        $this->actingAs($owner, 'sanctum')
            ->patchJson("/api/shop/settings/products/{$foreign->id}/toggle")
            ->assertForbidden()
            ->assertExactJson(['message' => 'Unauthorized']);

        $this->deleteJson("/api/shop/settings/products/{$foreign->id}")->assertForbidden();
        $this->assertModelExists($foreign);
    }

    public function test_customer_cannot_open_someone_elses_order(): void
    {
        $order = Order::factory()->create(['customer_id' => Customer::factory()]);

        $this->actingAs(User::factory()->create(['role' => 'customer']), 'sanctum')
            ->getJson("/api/customer/orders/{$order->id}")
            ->assertForbidden()
            ->assertExactJson(['message' => 'Unauthorized Access']);
    }

    public function test_redemption_policy(): void
    {
        $redemption = Redemption::factory()->create();
        $owner = $redemption->shop->user;
        $customerUser = User::factory()->create(['role' => 'customer']);
        $redemption->customer->update(['user_id' => $customerUser->id]);

        $this->assertTrue($owner->can('apply', $redemption));
        $this->assertTrue($owner->can('view', $redemption));
        $this->assertTrue($customerUser->can('view', $redemption));
        $this->assertFalse($customerUser->can('apply', $redemption));
        $this->assertFalse(Shop::factory()->create()->user->can('apply', $redemption));
    }
}
