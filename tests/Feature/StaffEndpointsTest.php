<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StaffEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->shop = Shop::factory()->create();
    }

    public function test_owner_invites_and_the_invitee_accepts_and_signs_in(): void
    {
        Sanctum::actingAs($this->shop->user);

        $this->getJson('/api/v1/shop/staff')
            ->assertOk()
            ->assertJsonPath('seats.used', 1)
            ->assertJsonPath('staff.0.role', 'owner')
            ->assertJsonCount(7, 'permissions');

        $url = $this->postJson('/api/v1/shop/staff', ['name' => 'Jason', 'email' => 'jason@example.com', 'role' => 'cashier'])
            ->assertCreated()
            ->assertJsonPath('member.status', 'invited')
            ->json('invite_url');
        $token = basename($url);

        $this->getJson("/api/v1/invites/{$token}")->assertOk()->assertJsonPath('invite.role', 'cashier');

        $this->postJson("/api/v1/invites/{$token}/accept", ['name' => 'Jason Tan', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass'])
            ->assertOk()
            ->assertJsonPath('user.shop_role', 'cashier')
            ->assertJsonPath('user.shop_permissions', ['take_orders', 'mark_sold_out', 'redeem'])
            ->assertJsonStructure(['token']);

        $this->getJson("/api/v1/invites/{$token}")->assertNotFound();
    }

    public function test_roles_limit_what_staff_can_reach(): void
    {
        $kitchen = ShopStaff::factory()->for($this->shop)->role('kitchen')->create();
        $product = Product::factory()->for($this->shop)->create();
        Sanctum::actingAs($kitchen->user);

        $this->getJson('/api/v1/shop/orders')->assertOk();
        $this->patchJson("/api/v1/shop/settings/products/{$product->id}/stock", ['is_sold_out' => true])->assertOk();
        $this->patchJson("/api/v1/shop/settings/products/{$product->id}/stock", ['stock_qty' => 5])->assertForbidden();
        $this->postJson('/api/v1/shop/settings/products', ['name' => 'X', 'price' => 1])->assertForbidden();
        $this->postJson('/api/v1/shop/redemptions/verify', ['code' => 'ABCDEF'])->assertForbidden();
        $this->getJson('/api/v1/shop/staff')->assertForbidden();
    }

    public function test_only_managers_and_owners_cancel_completed_orders(): void
    {
        $cashier = ShopStaff::factory()->for($this->shop)->create();
        $order = Order::factory()->for($this->shop)->create(['status' => 'completed']);

        Sanctum::actingAs($cashier->user);
        $this->patchJson("/api/v1/shop/orders/{$order->id}/status", ['status' => 'cancelled'])->assertForbidden();

        Sanctum::actingAs($this->shop->user);
        $this->patchJson("/api/v1/shop/orders/{$order->id}/status", ['status' => 'cancelled'])->assertOk();

        // A paid counter order counts too, and cancelling marks it refunded.
        $product = Product::factory()->for($this->shop)->create(['price' => 4]);
        $paid = $this->postJson('/api/v1/shop/orders', ['items' => [['product_id' => $product->id, 'quantity' => 1]], 'payment_method' => 'cash'])
            ->assertCreated()->assertJsonPath('order.payment_status', 'paid')->assertJsonPath('order.payment_method', 'cash')->json('order.id');

        Sanctum::actingAs($cashier->user);
        $this->patchJson("/api/v1/shop/orders/{$paid}/status", ['status' => 'cancelled'])->assertForbidden();
        Sanctum::actingAs($this->shop->user);
        $this->patchJson("/api/v1/shop/orders/{$paid}/status", ['status' => 'cancelled'])->assertOk()->assertJsonPath('order.payment_status', 'refunded');
    }

    public function test_deactivated_staff_lose_access_and_cannot_sign_in(): void
    {
        $member = ShopStaff::factory()->for($this->shop)->create();
        $member->user->update(['password' => 'secret-pass']);

        Sanctum::actingAs($this->shop->user);
        $this->postJson("/api/v1/shop/staff/{$member->id}/deactivate")->assertOk()->assertJsonPath('member.status', 'inactive');
        $this->postJson("/api/v1/shop/staff/{$this->shop->user->membership->id}/deactivate")->assertUnprocessable();

        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->postJson('/api/v1/login', ['email' => $member->user->email, 'password' => 'secret-pass'])->assertForbidden();

        Sanctum::actingAs($member->user->fresh());
        $this->getJson('/api/v1/shop/orders')->assertForbidden();
    }

    public function test_owners_cannot_manage_another_shops_staff(): void
    {
        $other = ShopStaff::factory()->create();
        Sanctum::actingAs($this->shop->user);

        $this->putJson("/api/v1/shop/staff/{$other->id}", ['role' => 'manager'])->assertForbidden();
        $this->postJson("/api/v1/shop/staff/{$other->id}/deactivate")->assertForbidden();
    }
}
