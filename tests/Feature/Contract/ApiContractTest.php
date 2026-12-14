<?php

namespace Tests\Feature\Contract;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductAddon;
use App\Models\ProductVariant;
use App\Models\Redemption;
use App\Models\Shop;
use App\Models\ShopSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Locks the response shape of every existing /api endpoint the React app
 * uses, so the backend restructure (issue #1 onwards) cannot break it.
 */
class ApiContractTest extends TestCase
{
    use RefreshDatabase;
    use ShapeSnapshots;

    private User $owner;

    private Shop $shop;

    private Product $product;

    private ProductVariant $variant;

    private ProductAddon $addon;

    private User $customerUser;

    private Customer $customer;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 10:00:00');

        $this->owner = User::factory()->create(['role' => 'shop']);
        $this->shop = Shop::factory()->create(['user_id' => $this->owner->id, 'initial' => 'KOPI']);
        $this->product = Product::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Latte', 'price' => 10]);
        $this->variant = ProductVariant::factory()->create(['product_id' => $this->product->id, 'name' => 'Cold', 'price_modifier' => 1]);
        $this->addon = ProductAddon::factory()->create(['product_id' => $this->product->id, 'name' => 'Extra shot', 'price' => 2]);

        $this->customerUser = User::factory()->create(['role' => 'customer']);
        $this->customer = Customer::factory()->create([
            'shop_id' => $this->shop->id,
            'user_id' => $this->customerUser->id,
            'collect_points' => 12,
        ]);

        $this->order = Order::factory()->create([
            'shop_id' => $this->shop->id,
            'customer_id' => $this->customer->id,
            'status' => 'completed',
            'tracking_token' => 'tok123',
        ]);
        $this->order->items()->create([
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => 13,
            'subtotal' => 13,
            'variant' => 'Cold',
            'addons' => [['id' => $this->addon->id, 'name' => 'Extra shot', 'price' => '2.00']],
            'note' => 'Less sugar',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function orderPayload(): array
    {
        return [
            'items' => [[
                'product_id' => $this->product->id,
                'quantity' => 2,
                'variant' => 'Cold',
                'addons' => [$this->addon->id],
                'note' => 'No ice',
            ]],
            'customer_id' => $this->customer->id,
            'notes' => 'Counter',
        ];
    }

    // ─── Public ──────────────────────────────────────────────────

    public function test_public_endpoints(): void
    {
        $this->assertShapeSnapshot('public.shop', $this->getJson('/api/public/shop/KOPI'));
        $this->assertShapeSnapshot('public.products', $this->getJson('/api/public/shop/KOPI/products'));
        $this->assertShapeSnapshot('public.order-status', $this->getJson("/api/public/orders/{$this->order->id}?token=tok123"));

        $placed = $this->postJson('/api/public/orders', [
            'shop_id' => $this->shop->id,
            'items' => $this->orderPayload()['items'],
            'customer_name' => 'Guest',
            'customer_phone' => '0123',
        ]);
        $this->assertShapeSnapshot('public.order-store', $placed);
        $this->assertShapeSnapshot('public.order-store-invalid', $this->postJson('/api/public/orders', []));
    }

    public function test_public_order_rejected_when_shop_closed(): void
    {
        $this->shop->update(['operation_hours' => Shop::factory()->closed()->make()->operation_hours]);

        $response = $this->postJson('/api/public/orders', [
            'shop_id' => $this->shop->id,
            'items' => $this->orderPayload()['items'],
            'customer_name' => 'Guest',
        ]);
        $this->assertShapeSnapshot('public.order-store-closed', $response);
    }

    // ─── Auth ────────────────────────────────────────────────────

    public function test_auth_endpoints(): void
    {
        // Each call runs as a fresh guest, like separate requests from the SPA.
        $this->assertShapeSnapshot('auth.login-failed', $this->postJson('/api/login', ['email' => $this->owner->email, 'password' => 'nope']));
        $this->assertShapeSnapshot('auth.register-invalid', $this->postJson('/api/register', []));
        $this->assertShapeSnapshot('auth.register', $this->postJson('/api/register', [
            'name' => 'New', 'email' => 'new@example.com', 'password' => 'password123', 'password_confirmation' => 'password123',
        ]));
        $this->app['auth']->forgetGuards();
        $this->assertShapeSnapshot('auth.login', $this->postJson('/api/login', ['email' => $this->owner->email, 'password' => 'password']));
        $this->assertShapeSnapshot('auth.user', $this->actingAs($this->owner, 'sanctum')->getJson('/api/user'));
    }

    // ─── Shop ────────────────────────────────────────────────────

    public function test_shop_order_endpoints(): void
    {
        $this->actingAs($this->owner, 'sanctum');

        $this->assertShapeSnapshot('shop.orders.index', $this->getJson('/api/shop/orders'));
        $this->assertShapeSnapshot('shop.orders.create', $this->getJson('/api/shop/orders/create'));
        $this->assertShapeSnapshot('shop.orders.store', $this->postJson('/api/shop/orders', $this->orderPayload()));
        $this->assertShapeSnapshot('shop.orders.store-invalid', $this->postJson('/api/shop/orders', []));
        $this->assertShapeSnapshot('shop.orders.show', $this->getJson("/api/shop/orders/{$this->order->id}"));
        $this->assertShapeSnapshot('shop.orders.status', $this->patchJson("/api/shop/orders/{$this->order->id}/status", ['status' => 'preparing']));
        $this->assertShapeSnapshot('shop.orders.status-invalid', $this->patchJson("/api/shop/orders/{$this->order->id}/status", ['status' => 'bogus']));
        $this->assertShapeSnapshot('shop.orders.archive', $this->postJson('/api/shop/orders/archive'));

        $this->order->update(['status' => 'completed', 'is_archived' => true]);
        $date = $this->order->fresh()->business_date->toDateString();
        $this->assertShapeSnapshot('shop.orders.archived', $this->getJson('/api/shop/orders/archived'));
        $this->assertShapeSnapshot('shop.orders.archived-day', $this->getJson("/api/shop/orders/archived/day/{$date}"));
    }

    public function test_shop_cannot_touch_another_shops_order(): void
    {
        $other = Order::factory()->create();
        $this->actingAs($this->owner, 'sanctum');

        $this->assertShapeSnapshot('shop.orders.show-forbidden', $this->getJson("/api/shop/orders/{$other->id}"));
        $this->assertShapeSnapshot('shop.orders.status-forbidden', $this->patchJson("/api/shop/orders/{$other->id}/status", ['status' => 'completed']));
    }

    public function test_shop_dashboard_and_customers(): void
    {
        $this->actingAs($this->owner, 'sanctum');

        foreach (['daily', 'weekly', 'monthly', 'yearly'] as $period) {
            $this->assertShapeSnapshot("shop.dashboard.{$period}", $this->getJson("/api/shop/dashboard?period={$period}"));
        }
        $this->assertShapeSnapshot('shop.customers.index', $this->getJson('/api/shop/customers'));
        $this->assertShapeSnapshot('shop.customers.store', $this->postJson('/api/shop/customers', ['name' => 'Ali', 'phone' => '012']));
        $this->assertShapeSnapshot('shop.customers.store-invalid', $this->postJson('/api/shop/customers', []));
    }

    public function test_shop_settings_endpoints(): void
    {
        $this->actingAs($this->owner, 'sanctum');

        $this->assertShapeSnapshot('shop.settings.index', $this->getJson('/api/shop/settings'));
        $this->assertShapeSnapshot('shop.settings.update', $this->postJson('/api/shop/settings', [
            'shop_name' => 'Kopi Co', 'initial' => 'KOPI', 'day_start_time' => '06:00',
            'operation_hours' => json_encode([['day' => 1, 'is_closed' => false, 'start_time' => '08:00', 'end_time' => '18:00']]),
        ]));
        $this->assertShapeSnapshot('shop.settings.update-invalid', $this->postJson('/api/shop/settings', []));
        $this->assertShapeSnapshot('shop.settings.colors', $this->putJson('/api/shop/settings/colors', ['primary_color' => '#ff0000']));
        $this->assertShapeSnapshot('shop.settings.user', $this->getJson('/api/shop/settings/user'));
        $this->assertShapeSnapshot('shop.settings.user-update', $this->putJson('/api/shop/settings/user', ['name' => 'Owner', 'email' => 'owner@example.com']));
        $this->assertShapeSnapshot('shop.settings.password-wrong', $this->putJson('/api/shop/settings/password', [
            'current_password' => 'nope', 'password' => 'newpassword', 'password_confirmation' => 'newpassword',
        ]));
        $this->assertShapeSnapshot('shop.settings.password', $this->putJson('/api/shop/settings/password', [
            'current_password' => 'password', 'password' => 'newpassword', 'password_confirmation' => 'newpassword',
        ]));
    }

    public function test_shop_product_endpoints(): void
    {
        $this->actingAs($this->owner, 'sanctum');

        $this->assertShapeSnapshot('shop.products.index', $this->getJson('/api/shop/settings/products'));
        $created = $this->postJson('/api/shop/settings/products', [
            'name' => 'Mocha', 'price' => 12,
            'variants' => [['name' => 'Hot', 'price_modifier' => 0, 'is_default' => true]],
            'addons' => [['name' => 'Cream', 'price' => 1]],
        ]);
        $this->assertShapeSnapshot('shop.products.store', $created);
        $this->assertShapeSnapshot('shop.products.store-invalid', $this->postJson('/api/shop/settings/products', []));
        $this->assertShapeSnapshot('shop.products.update', $this->putJson("/api/shop/settings/products/{$this->product->id}", [
            'name' => 'Latte 2', 'price' => 11,
            'variants' => [['id' => $this->variant->id, 'name' => 'Iced', 'price_modifier' => 1]],
        ]));
        $this->assertShapeSnapshot('shop.products.toggle', $this->patchJson("/api/shop/settings/products/{$this->product->id}/toggle"));
        $this->assertShapeSnapshot('shop.products.reorder', $this->putJson('/api/shop/settings/products/reorder', ['product_ids' => [$this->product->id]]));

        $foreign = Product::factory()->create();
        $this->assertShapeSnapshot('shop.products.update-forbidden', $this->putJson("/api/shop/settings/products/{$foreign->id}", ['name' => 'x', 'price' => 1]));
        $this->assertShapeSnapshot('shop.products.destroy', $this->deleteJson("/api/shop/settings/products/{$created->json('product.id')}"));
    }

    public function test_shop_redemption_endpoints(): void
    {
        Redemption::factory()->create(['shop_id' => $this->shop->id, 'customer_id' => $this->customer->id, 'redemption_code' => 'ABC123']);
        $this->actingAs($this->owner, 'sanctum');

        $this->assertShapeSnapshot('shop.redemptions.index', $this->getJson('/api/shop/redemptions'));
        $this->assertShapeSnapshot('shop.redemptions.verify', $this->postJson('/api/shop/redemptions/verify', ['code' => 'abc123']));
        $this->assertShapeSnapshot('shop.redemptions.verify-missing', $this->postJson('/api/shop/redemptions/verify', ['code' => 'ZZZZZZ']));
        $this->assertShapeSnapshot('shop.redemptions.apply', $this->postJson('/api/shop/redemptions/apply', ['code' => 'ABC123']));
    }

    // ─── Customer ────────────────────────────────────────────────

    public function test_customer_endpoints(): void
    {
        $this->actingAs($this->customerUser, 'sanctum');

        $this->assertShapeSnapshot('customer.dashboard', $this->getJson('/api/customer/dashboard'));
        $this->assertShapeSnapshot('customer.orders.index', $this->getJson('/api/customer/orders'));
        $this->assertShapeSnapshot('customer.orders.show', $this->getJson("/api/customer/orders/{$this->order->id}"));
        $this->assertShapeSnapshot('customer.rewards', $this->getJson('/api/customer/rewards'));
        $this->assertShapeSnapshot('customer.profile', $this->getJson('/api/customer/profile'));
        $this->assertShapeSnapshot('customer.profile-update', $this->putJson('/api/customer/profile', ['name' => 'Cust', 'email' => 'cust@example.com']));
        $this->assertShapeSnapshot('customer.password-wrong', $this->putJson('/api/customer/profile/password', [
            'current_password' => 'nope', 'password' => 'newpassword', 'password_confirmation' => 'newpassword',
        ]));

        $fav = $this->postJson('/api/customer/favorites', ['order_id' => $this->order->id]);
        $this->assertShapeSnapshot('customer.favorites.store', $fav);
        $this->assertShapeSnapshot('customer.favorites.index', $this->getJson('/api/customer/favorites'));
        $this->assertShapeSnapshot('customer.favorites.destroy', $this->deleteJson("/api/customer/favorites/{$fav->json('favorite.id')}"));

        $this->assertShapeSnapshot('customer.redemptions.store', $this->postJson('/api/customer/redemptions', ['shop_id' => $this->shop->id]));
        $this->assertShapeSnapshot('customer.redemptions.index', $this->getJson('/api/customer/redemptions'));

        $guest = Order::factory()->create(['shop_id' => $this->shop->id, 'tracking_token' => 'guesttok', 'status' => 'completed', 'total_cups' => 2]);
        $this->assertShapeSnapshot('customer.claim', $this->postJson('/api/customer/claim-order', ['order_id' => $guest->id, 'tracking_token' => 'guesttok']));
    }

    public function test_customer_redemption_needs_enough_points(): void
    {
        $this->customer->update(['collect_points' => 1]);
        $this->actingAs($this->customerUser, 'sanctum');

        $this->assertShapeSnapshot('customer.redemptions.store-insufficient', $this->postJson('/api/customer/redemptions', ['shop_id' => $this->shop->id]));
    }

    // ─── Admin ───────────────────────────────────────────────────

    public function test_admin_endpoints(): void
    {
        ShopSubscription::factory()->create(['shop_id' => $this->shop->id]);
        $admin = User::factory()->create(['role' => 'system_owner']);
        $this->actingAs($admin, 'sanctum');

        $this->assertShapeSnapshot('admin.dashboard', $this->getJson('/api/admin/dashboard'));
        $this->assertShapeSnapshot('admin.tenants.index', $this->getJson('/api/admin/tenants'));
        $this->assertShapeSnapshot('admin.tenants.show', $this->getJson("/api/admin/tenants/{$this->shop->id}"));
        $this->assertShapeSnapshot('admin.tenants.toggle', $this->patchJson("/api/admin/tenants/{$this->shop->id}/toggle"));
        $this->assertShapeSnapshot('admin.tenants.store', $this->postJson('/api/admin/tenants', [
            'name' => 'T', 'email' => 't@example.com', 'password' => 'password123', 'shop_name' => 'T Shop', 'initial' => 'TSHOP',
        ]));
        $this->assertShapeSnapshot('admin.subscriptions.index', $this->getJson("/api/admin/tenants/{$this->shop->id}/subscriptions"));
        $this->assertShapeSnapshot('admin.subscriptions.store', $this->postJson("/api/admin/tenants/{$this->shop->id}/subscriptions", [
            'amount' => 50, 'payment_date' => '2026-12-01', 'valid_until' => '2027-01-01', 'notes' => 'Paid',
        ]));
        $this->assertShapeSnapshot('admin.recalculate', $this->postJson('/api/admin/recalculate-points'));
    }

    public function test_role_middleware_blocks_wrong_role(): void
    {
        $this->actingAs($this->customerUser, 'sanctum');
        $this->assertShapeSnapshot('role.forbidden', $this->getJson('/api/shop/orders'));
    }
}
