<?php

namespace Tests\Feature\Domain;

use App\Domain\Analytics\CustomerReport;
use App\Domain\Analytics\PlatformReport;
use App\Domain\Analytics\ShopReport;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AnalyticsReportsTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00:00'); // a Thursday
        $this->shop = Shop::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function completedOrder(string $businessDate, int $cups, float $amount, ?Customer $customer = null): Order
    {
        $product = Product::factory()->create(['shop_id' => $this->shop->id, 'name' => "P{$cups}"]);
        $order = Order::factory()->create([
            'shop_id' => $this->shop->id,
            'customer_id' => $customer?->id,
            'business_date' => $businessDate,
            'status' => 'completed',
            'total_cups' => $cups,
            'total_amount' => $amount,
        ]);
        $order->items()->create([
            'product_id' => $product->id, 'quantity' => $cups, 'unit_price' => $amount / $cups, 'subtotal' => $amount,
        ]);

        return $order;
    }

    public function test_shop_report_daily_uses_current_business_day(): void
    {
        $this->completedOrder('2026-12-10', 2, 20);
        $this->completedOrder('2026-12-09', 5, 50);
        Order::factory()->create(['shop_id' => $this->shop->id, 'business_date' => '2026-12-10', 'status' => 'pending']);

        $report = app(ShopReport::class)->forPeriod($this->shop, 'daily');

        $this->assertSame('2026-12-10', $report['current_business_date']);
        $this->assertEquals(2, $report['totalCups']);
        $this->assertSame(1, $report['totalOrders']);
        $this->assertEquals(20, $report['totalSales']);
        $this->assertSame(1, $report['pendingOrders']);
        $this->assertCount(1, $report['topProducts']);
        $this->assertEquals(2, $report['maxSold']);
    }

    public function test_shop_report_weekly_runs_monday_to_sunday(): void
    {
        $this->completedOrder('2026-12-07', 1, 10); // Monday
        $this->completedOrder('2026-12-13', 3, 30); // Sunday
        $this->completedOrder('2026-12-06', 9, 90); // previous Sunday

        $report = app(ShopReport::class)->forPeriod($this->shop, 'weekly');

        $this->assertNull($report['current_business_date']);
        $this->assertEquals(4, $report['totalCups']);
        $this->assertSame(2, $report['totalOrders']);
        $this->assertEquals(3, $report['maxSold']);
    }

    public function test_shop_report_ranks_top_customers_by_spend(): void
    {
        $big = Customer::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Big']);
        $small = Customer::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Small']);
        $this->completedOrder('2026-12-02', 1, 5, $small);
        $this->completedOrder('2026-12-03', 2, 40, $big);

        $report = app(ShopReport::class)->forPeriod($this->shop, 'monthly');

        $this->assertSame(['Big', 'Small'], $report['topCustomers']->pluck('name')->all());
    }

    public function test_shop_report_with_no_sales_keeps_max_sold_at_one(): void
    {
        $report = app(ShopReport::class)->forPeriod($this->shop, 'yearly');

        $this->assertSame(1, $report['maxSold']);
        $this->assertSame(0, $report['totalOrders']);
    }

    public function test_platform_overview_and_tenant_totals(): void
    {
        Shop::factory()->inactive()->create(['shop_name' => 'Sleepy']);
        ShopSubscription::factory()->create(['shop_id' => $this->shop->id, 'amount' => 50]);
        ShopSubscription::factory()->create(['shop_id' => $this->shop->id, 'amount' => 25]);
        $this->completedOrder('2026-12-10', 3, 30);
        Order::factory()->create(['shop_id' => $this->shop->id, 'status' => 'pending']);

        $report = app(PlatformReport::class);
        $overview = $report->overview();

        $this->assertEquals(75, $overview['totalIncome']);
        $this->assertSame(2, $overview['totalTenants']);
        $this->assertSame(1, $overview['activeTenants']);
        $this->assertSame(1, $overview['inactiveTenants']);
        $this->assertSame(2, $overview['totalOrders']);
        $this->assertEquals(3, $overview['totalCups']);

        $totals = $report->tenantTotals($this->shop);
        $this->assertSame(2, $totals['totalOrders']);
        $this->assertEquals(30, $totals['totalSales']);
        $this->assertSame(1, $totals['products']);
    }

    public function test_platform_tenant_search_and_status_filter(): void
    {
        Shop::factory()->inactive()->create(['shop_name' => 'Sleepy Beans']);
        Shop::factory()->create(['shop_name' => 'Awake Café']);

        $report = app(PlatformReport::class);

        $this->assertSame(['Sleepy Beans'], collect($report->tenants(['status' => 'inactive'])->items())->pluck('shop_name')->all());
        $this->assertSame(['Awake Café'], collect($report->tenants(['search' => 'Awake'])->items())->pluck('shop_name')->all());
        $this->assertSame(3, $report->tenants([])->total());
    }

    public function test_customer_report_spans_all_shops(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $here = Customer::factory()->create(['shop_id' => $this->shop->id, 'user_id' => $user->id, 'collect_points' => 3]);
        $there = Customer::factory()->create(['user_id' => $user->id, 'collect_points' => 0]);
        $this->completedOrder('2026-12-10', 3, 30, $here);
        Order::factory()->create(['shop_id' => $there->shop_id, 'customer_id' => $there->id, 'status' => 'pending', 'total_amount' => 99]);

        $report = app(CustomerReport::class);
        $overview = $report->overview($user);

        $this->assertSame(2, $overview['stats']['totalOrders']);
        $this->assertEquals(30, $overview['stats']['totalSpent']);
        $this->assertEquals(3, $overview['stats']['totalPoints']);
        $this->assertCount(2, $overview['recentOrders']);
        $this->assertSame([$here->id, $there->id], $report->rewards($user)->pluck('id')->all(), 'every card, fullest first, 0 stamps included');
    }
}
