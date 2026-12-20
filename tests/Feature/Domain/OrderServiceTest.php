<?php

namespace Tests\Feature\Domain;

use App\Domain\Orders\OrderService;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\ShopClosedException;
use App\Events\NewOrderReceived;
use App\Events\OrderStatusUpdated;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductAddon;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class OrderServiceTest extends TestCase
{
    use RefreshDatabase;

    private OrderService $service;

    private Shop $shop;

    private Product $product;

    private ProductAddon $addon;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([NewOrderReceived::class, OrderStatusUpdated::class]);

        $this->service = app(OrderService::class);
        $this->shop = Shop::factory()->create();
        $this->product = Product::factory()->create(['shop_id' => $this->shop->id, 'price' => 10]);
        ProductVariant::factory()->create(['product_id' => $this->product->id, 'name' => 'Large', 'price_modifier' => 2]);
        $this->addon = ProductAddon::factory()->create(['product_id' => $this->product->id, 'price' => 1.5]);
    }

    private function line(array $overrides = []): array
    {
        return array_merge([
            'product_id' => $this->product->id,
            'quantity' => 2,
            'variant' => 'Large',
            'addons' => [$this->addon->id],
            'note' => '<b>No ice</b>',
        ], $overrides);
    }

    public function test_shop_order_prices_variant_and_addons_server_side(): void
    {
        $order = $this->service->placeShopOrder($this->shop, ['items' => [$this->line()], 'notes' => 'Counter']);

        // (10 + 2 + 1.5) x 2
        $this->assertSame('27.00', $order->fresh()->total_amount);
        $this->assertSame(2, $order->total_cups);
        $this->assertSame('single', $order->type);
        $this->assertSame(OrderStatus::Pending, $order->status);

        $item = $order->items()->first();
        $this->assertSame('13.50', $item->unit_price);
        $this->assertSame('No ice', $item->note);
        $this->assertSame([['id' => $this->addon->id, 'name' => $this->addon->name, 'price' => '1.50']], $item->addons);

        Event::assertDispatched(NewOrderReceived::class);
    }

    public function test_shop_order_with_several_lines_is_bulk_and_null_addons(): void
    {
        $order = $this->service->placeShopOrder($this->shop, ['items' => [
            $this->line(['addons' => [], 'variant' => null]),
            $this->line(['addons' => [], 'variant' => null, 'quantity' => 1]),
        ]]);

        $this->assertSame('bulk', $order->type);
        $this->assertSame(3, $order->total_cups);
        $this->assertNull($order->items()->first()->addons);
    }

    public function test_shop_order_cannot_use_another_shops_product(): void
    {
        $foreign = Product::factory()->create();

        $this->expectException(ModelNotFoundException::class);
        $this->service->placeShopOrder($this->shop, ['items' => [$this->line(['product_id' => $foreign->id])]]);
    }

    public function test_public_order_refuses_closed_shop(): void
    {
        $closed = Shop::factory()->closed()->create();
        $product = Product::factory()->create(['shop_id' => $closed->id]);

        $this->expectException(ShopClosedException::class);
        $this->service->placePublicOrder($closed, [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'customer_name' => 'Guest',
        ]);
    }

    public function test_shop_order_refuses_closed_shop(): void
    {
        $closed = Shop::factory()->closed()->create();
        $product = Product::factory()->create(['shop_id' => $closed->id]);

        $this->expectException(ShopClosedException::class);
        $this->service->placeShopOrder($closed, ['items' => [['product_id' => $product->id, 'quantity' => 1]]]);
    }

    public function test_counter_endpoint_says_the_shop_is_closed(): void
    {
        $closed = Shop::factory()->closed()->create();
        $product = Product::factory()->create(['shop_id' => $closed->id]);

        $this->actingAs($closed->user)
            ->postJson('/api/shop/orders', ['items' => [['product_id' => $product->id, 'quantity' => 1]]])
            ->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'closed'));
        $this->assertSame(0, Order::count());
    }

    public function test_order_numbers_continue_from_the_highest_and_skip_taken_ones(): void
    {
        $this->shop->update(['initial' => 'KOL']);
        $first = $this->service->placeShopOrder($this->shop, ['items' => [$this->line()]]);
        $second = $this->service->placeShopOrder($this->shop, ['items' => [$this->line()]]);
        $this->assertStringEndsWith('-0001', $first->order_number);
        $this->assertStringEndsWith('-0002', $second->order_number);

        // A deleted order never frees its number for reuse.
        $first->items()->delete();
        $first->delete();
        $third = $this->service->placeShopOrder($this->shop, ['items' => [$this->line()]]);
        $this->assertStringEndsWith('-0003', $third->order_number);

        // Last year's order on the same day already holds the next number (the code has no year).
        $prefix = substr($third->order_number, 0, -4);
        Order::factory()->create(['shop_id' => $this->shop->id, 'order_number' => $prefix.'0004', 'business_date' => now()->subYear()->toDateString()]);
        $fifth = $this->service->placeShopOrder($this->shop, ['items' => [$this->line()]]);
        $this->assertSame($prefix.'0005', $fifth->order_number);
    }

    public function test_public_order_refuses_unavailable_product(): void
    {
        $this->product->update(['is_available' => false]);

        $this->expectException(ModelNotFoundException::class);
        $this->service->placePublicOrder($this->shop, ['items' => [$this->line()], 'customer_name' => 'Guest']);
    }

    public function test_public_guest_order_gets_tracking_token_and_clean_notes(): void
    {
        $order = $this->service->placePublicOrder($this->shop, [
            'items' => [$this->line()],
            'customer_name' => '<script>x</script>Ali',
            'customer_phone' => '0123',
        ]);

        $this->assertNull($order->customer_id);
        $this->assertSame(32, strlen($order->tracking_token));
        $this->assertSame('Public Order: xAli (0123)', $order->notes);
        $this->assertCount(1, $order->items()->first()->addons);
        Event::assertDispatched(NewOrderReceived::class);
    }

    public function test_public_order_by_signed_in_user_links_customer_record(): void
    {
        $user = User::factory()->create(['role' => 'customer']);

        $order = $this->service->placePublicOrder($this->shop, ['items' => [$this->line()], 'customer_name' => 'Ali'], $user);
        $again = $this->service->placePublicOrder($this->shop, ['items' => [$this->line()], 'customer_name' => 'Ali'], $user);

        $this->assertNotNull($order->customer_id);
        $this->assertSame($order->customer_id, $again->customer_id);
        $this->assertSame(1, Customer::where('user_id', $user->id)->count());
    }

    public function test_completing_awards_stamps_once_and_reverting_takes_them_back(): void
    {
        $customer = Customer::factory()->create(['shop_id' => $this->shop->id, 'collect_points' => 1]);
        $order = Order::factory()->create(['shop_id' => $this->shop->id, 'customer_id' => $customer->id, 'total_cups' => 3]);

        $this->service->changeStatus($order, 'completed');
        $this->service->changeStatus($order, 'completed');
        $this->assertSame(4, $customer->fresh()->collect_points);

        $this->service->changeStatus($order, 'preparing');
        $this->assertSame(1, $customer->fresh()->collect_points);
        $this->assertSame(OrderStatus::Preparing, $order->status);

        Event::assertDispatched(OrderStatusUpdated::class);
    }

    public function test_reverting_never_leaves_negative_stamps(): void
    {
        $customer = Customer::factory()->create(['shop_id' => $this->shop->id, 'collect_points' => 0]);
        $order = Order::factory()->create([
            'shop_id' => $this->shop->id, 'customer_id' => $customer->id, 'total_cups' => 3, 'status' => 'completed',
        ]);

        $this->service->changeStatus($order, 'cancelled');

        $this->assertSame(0, $customer->fresh()->collect_points);
    }

    public function test_archive_only_touches_finished_orders(): void
    {
        $done = Order::factory()->create(['shop_id' => $this->shop->id, 'status' => 'completed']);
        $cancelled = Order::factory()->create(['shop_id' => $this->shop->id, 'status' => 'cancelled']);
        $active = Order::factory()->create(['shop_id' => $this->shop->id, 'status' => 'preparing']);
        $otherShop = Order::factory()->create(['status' => 'completed']);

        $this->assertSame(2, $this->service->archiveFinished($this->shop));
        $this->assertTrue($done->fresh()->is_archived);
        $this->assertTrue($cancelled->fresh()->is_archived);
        $this->assertFalse($active->fresh()->is_archived);
        $this->assertFalse($otherShop->fresh()->is_archived);
    }

    public function test_claiming_a_completed_guest_order_awards_stamps(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $order = Order::factory()->create([
            'shop_id' => $this->shop->id, 'tracking_token' => 'tok', 'status' => 'completed', 'total_cups' => 2,
        ]);

        $claim = $this->service->claimGuestOrder($user, $order->id, 'tok');

        $this->assertSame(2, $claim['stamps']);
        $this->assertSame(2, $claim['customer']->collect_points);
        $this->assertSame($claim['customer']->id, $order->fresh()->customer_id);
        $this->assertNull($this->service->claimGuestOrder($user, $order->id, 'tok'), 'cannot claim twice');
    }

    public function test_claim_rejects_wrong_token_and_old_orders(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $order = Order::factory()->create(['shop_id' => $this->shop->id, 'tracking_token' => 'tok']);

        $this->assertNull($this->service->claimGuestOrder($user, $order->id, 'wrong'));

        $this->travel(49)->hours();
        $this->assertNull($this->service->claimGuestOrder($user, $order->id, 'tok'));
    }

    public function test_ready_sits_between_preparing_and_completed(): void
    {
        $customer = Customer::factory()->create(['shop_id' => $this->shop->id]);
        $order = Order::factory()->create(['shop_id' => $this->shop->id, 'customer_id' => $customer->id, 'total_cups' => 2]);

        $steps = [];
        while ($next = $order->status->next()) {
            $this->service->changeStatus($order, $next);
            $steps[] = $order->status->value;
            if ($next === OrderStatus::Ready) {
                $this->assertSame(0, $customer->fresh()->collect_points, 'ready is not completed yet');
            }
        }

        $this->assertSame(['preparing', 'ready', 'completed'], $steps);
        $this->assertSame(2, $customer->fresh()->collect_points);
        $this->assertNull(OrderStatus::Cancelled->next());
    }

    public function test_ready_orders_are_not_archived(): void
    {
        $ready = Order::factory()->create(['shop_id' => $this->shop->id, 'status' => 'ready']);

        $this->assertSame(0, $this->service->archiveFinished($this->shop));
        $this->assertFalse($ready->fresh()->is_archived);
        $this->assertFalse(OrderStatus::Ready->isFinished());
    }

    public function test_status_endpoint_accepts_ready_and_rejects_unknown(): void
    {
        $order = Order::factory()->create(['shop_id' => $this->shop->id]);
        $this->actingAs($this->shop->user, 'sanctum');

        $this->patchJson("/api/shop/orders/{$order->id}/status", ['status' => 'ready'])
            ->assertOk()
            ->assertJsonPath('order.status', 'ready');
        $this->patchJson("/api/v1/shop/orders/{$order->id}/status", ['status' => 'served'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_each_status_records_when_it_was_first_reached(): void
    {
        $this->travelTo(now()->setTime(10, 36));
        $order = $this->service->placeShopOrder($this->shop, ['items' => [$this->line()]]);

        $this->travelTo(now()->setTime(10, 38));
        $this->service->changeStatus($order, OrderStatus::Preparing);
        $this->travelTo(now()->setTime(10, 44));
        $this->service->changeStatus($order, OrderStatus::Ready);
        $this->travelTo(now()->setTime(10, 50));
        $this->service->changeStatus($order, OrderStatus::Preparing); // back by mistake
        $this->service->changeStatus($order, OrderStatus::Ready);

        $order->refresh();
        $this->assertSame('10:38', $order->preparing_at->format('H:i'), 'first time kept');
        $this->assertSame('10:44', $order->ready_at->format('H:i'));
        $this->assertNull($order->completed_at);

        Event::assertDispatched(OrderStatusUpdated::class, fn ($e) => isset($e->broadcastWith()['order']['ready_at']));
    }
}
