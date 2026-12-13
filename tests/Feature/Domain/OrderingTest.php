<?php

namespace Tests\Feature\Domain;

use App\Domain\Ordering\OrderingException;
use App\Domain\Ordering\PickupSlots;
use App\Domain\Orders\OrderService;
use App\Domain\Orders\ShopClosedException;
use App\Events\NewOrderReceived;
use App\Events\OrderStatusUpdated;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopTable;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class OrderingTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([NewOrderReceived::class, OrderStatusUpdated::class]);
        // Wednesday 10:00; open every day 08:00–12:00.
        Carbon::setTestNow(Carbon::parse('2026-12-16 10:00:00'));
        $this->shop = Shop::factory()->create([
            'operation_hours' => collect(range(0, 6))->map(fn ($d) => ['day' => $d, 'is_closed' => false, 'start_time' => '08:00', 'end_time' => '12:00'])->all(),
            'tables_enabled' => true,
            'pickup_scheduling_enabled' => true,
            'pickup_slot_minutes' => 30,
            'pickup_lead_minutes' => 20,
            'pickup_slot_capacity' => 1,
        ]);
        $this->product = Product::factory()->for($this->shop)->create(['price' => 5]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function order(array $extra = []): array
    {
        return ['items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'customer_name' => 'Ali'] + $extra;
    }

    public function test_slots_start_after_the_lead_time_and_stop_at_closing(): void
    {
        $slots = app(PickupSlots::class)->forDate($this->shop, now()->startOfDay());

        $this->assertSame(['10:30am', '11:00am', '11:30am'], $slots->pluck('label')->all());
        $this->assertCount(4 * 2 / 1 * 1 + 0, app(PickupSlots::class)->forDate($this->shop, now()->addDay()->startOfDay())->take(8));
    }

    public function test_a_full_slot_is_refused_and_cancelled_orders_free_it(): void
    {
        $orders = app(OrderService::class);
        $at = now()->setTime(11, 0)->toIso8601String();

        $first = $orders->placePublicOrder($this->shop, $this->order(['pickup_at' => $at]));
        $this->assertSame('takeaway', $first->fulfilment);
        $this->assertTrue($first->pickup_at->eq(now()->setTime(11, 0)));

        $this->assertThrows(fn () => $orders->placePublicOrder($this->shop, $this->order(['pickup_at' => $at])), OrderingException::class);

        $orders->changeStatus($first, 'cancelled');
        $this->assertNotNull($orders->placePublicOrder($this->shop, $this->order(['pickup_at' => $at]))->id);
    }

    public function test_times_off_the_grid_or_too_soon_are_refused(): void
    {
        $orders = app(OrderService::class);

        $this->assertThrows(fn () => $orders->placePublicOrder($this->shop, $this->order(['pickup_at' => now()->setTime(11, 10)->toIso8601String()])), OrderingException::class);
        $this->assertThrows(fn () => $orders->placePublicOrder($this->shop, $this->order(['pickup_at' => now()->setTime(10, 0)->toIso8601String()])), OrderingException::class);

        $this->shop->update(['pickup_scheduling_enabled' => false]);
        $this->assertThrows(fn () => $orders->placePublicOrder($this->shop, $this->order(['pickup_at' => now()->setTime(11, 0)->toIso8601String()])), OrderingException::class);
    }

    public function test_closed_shops_take_pre_orders_for_tomorrow_only(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 20:00:00'));
        $orders = app(OrderService::class);

        $this->assertThrows(fn () => $orders->placePublicOrder($this->shop, $this->order()), ShopClosedException::class);

        $order = $orders->placePublicOrder($this->shop, $this->order(['pickup_at' => Carbon::parse('2026-12-17 08:30')->toIso8601String()]));
        $this->assertSame('2026-12-17 08:30', $order->pickup_at->format('Y-m-d H:i'));
        $this->assertSame(['2026-12-17', '2026-12-18'], app(PickupSlots::class)->dates($this->shop)->all());
    }

    public function test_table_qr_orders_are_dine_in_at_that_table(): void
    {
        $table = ShopTable::factory()->for($this->shop)->create(['label' => 'T3']);
        $orders = app(OrderService::class);

        $order = $orders->placePublicOrder($this->shop, $this->order(['table_token' => $table->qr_token]));
        $this->assertSame('dine_in', $order->fulfilment);
        $this->assertSame($table->id, $order->table_id);

        $this->assertThrows(fn () => $orders->placePublicOrder($this->shop, $this->order(['table_token' => 'nope'])), OrderingException::class);

        $table->update(['is_active' => false]);
        $this->assertThrows(fn () => $orders->placePublicOrder($this->shop, $this->order(['table_token' => $table->qr_token])), OrderingException::class);

        $table->update(['is_active' => true]);
        $this->shop->update(['tables_enabled' => false]);
        $this->assertThrows(fn () => $orders->placePublicOrder($this->shop, $this->order(['table_token' => $table->qr_token])), OrderingException::class);
    }
}
