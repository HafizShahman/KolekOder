<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Redemption;
use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShopOverviewTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-12 15:00:00'); // Saturday
        $this->shop = Shop::factory()->create();
    }

    private function order(string $date, float $total, array $extra = []): Order
    {
        return Order::create(array_merge([
            'shop_id' => $this->shop->id, 'order_number' => 'T-'.(++$this->n), 'type' => 'single', 'status' => 'completed',
            'total_amount' => $total, 'total_cups' => 1, 'business_date' => $date, 'payment_status' => 'paid', 'payment_method' => 'cash',
        ], $extra));
    }

    public function test_overview_compares_with_same_weekday_last_week_and_lists_what_needs_attention(): void
    {
        $regular = Customer::factory()->create(['shop_id' => $this->shop->id]);
        $newbie = Customer::factory()->create(['shop_id' => $this->shop->id]);

        $this->order('2026-12-12', 30, ['customer_id' => $regular->id]);
        $this->order('2026-12-12', 10, ['customer_id' => $newbie->id]);
        $this->order('2026-12-12', 5, ['status' => 'preparing']);
        $this->order('2026-12-12', 8, ['status' => 'pending', 'payment_status' => 'awaiting']); // unpaid online: hidden
        $this->order('2026-12-05', 20, ['customer_id' => $regular->id]); // last Saturday
        $this->order('2026-12-10', 12);

        Product::factory()->for($this->shop)->create(['name' => 'Sourdough', 'stock_qty' => 3, 'low_stock_threshold' => 5]);
        Product::factory()->for($this->shop)->create(['name' => 'Cheese tart', 'is_sold_out' => true]);
        Product::factory()->for($this->shop)->create(['name' => 'Plenty', 'stock_qty' => 50, 'low_stock_threshold' => 5]);
        Redemption::create(['customer_id' => $regular->id, 'shop_id' => $this->shop->id, 'points_used' => 10, 'redemption_code' => 'ABC123', 'status' => 'pending', 'expires_at' => now()->addMinutes(5)]);

        Sanctum::actingAs($this->shop->user);
        $r = $this->getJson('/api/shop/overview')->assertOk();

        $r->assertJsonPath('compare_to', '2026-12-05')
            ->assertJsonPath('kpis.revenue.value', 40)
            ->assertJsonPath('kpis.revenue.previous', 20)
            ->assertJsonPath('kpis.orders.value', 2)
            ->assertJsonPath('kpis.orders.in_progress', 1)
            ->assertJsonPath('live', ['pending' => 0, 'preparing' => 1, 'ready' => 0])
            ->assertJsonPath('kpis.average_order.value', 20)
            ->assertJsonPath('kpis.repeat_customers.share', 50)
            ->assertJsonPath('kpis.repeat_customers.members_active', 2)
            ->assertJsonCount(5, 'recent_orders')
            ->assertJsonCount(7, 'week')
            ->assertJsonPath('week.6.today', true)
            ->assertJsonPath('week.6.revenue', 40)
            ->assertJsonPath('week.4.revenue', 12);

        $kinds = collect($r->json('attention'))->pluck('kind', 'label')->all();
        $this->assertSame(['Cheese tart' => 'sold_out', 'Sourdough' => 'low_stock', '' => 'rewards_waiting'], $kinds);

        $this->getJson('/api/shop/overview?range=7d')->assertOk()->assertJsonPath('kpis.revenue.value', 52);
    }

    public function test_public_plans_list_only_active_plans(): void
    {
        Plan::where('slug', 'business')->update(['is_active' => false]);
        $active = Plan::where('is_active', true)->count();

        $this->getJson('/api/public/plans')->assertOk()
            ->assertJsonCount($active, 'plans')
            ->assertJsonPath('plans.0.slug', 'solo')
            ->assertJsonPath('plans.0.limits.staff_seats', 0)
            ->assertJsonMissingPath('plans.0.id');
    }
}
