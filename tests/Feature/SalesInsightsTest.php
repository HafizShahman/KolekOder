<?php

namespace Tests\Feature;

use App\Domain\Billing\SubscriptionService;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Redemption;
use App\Models\Shop;
use App\Models\ShopStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SalesInsightsTest extends TestCase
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

    private function order(string $date, string $time, float $total, Product $product, int $qty, array $extra = []): Order
    {
        $o = Order::create(array_merge([
            'shop_id' => $this->shop->id, 'order_number' => 'T-'.(++$this->n), 'type' => 'counter', 'status' => 'completed',
            'total_amount' => $total, 'total_cups' => $qty, 'business_date' => $date, 'payment_status' => 'paid', 'payment_method' => 'cash',
        ], $extra));
        $o->forceFill(['created_at' => "{$date} {$time}"])->save();
        $o->items()->create(['product_id' => $product->id, 'quantity' => $qty, 'unit_price' => $total / $qty, 'subtotal' => $total]);

        return $o;
    }

    public function test_kpis_series_best_sellers_and_busiest_hours(): void
    {
        $latte = Product::factory()->for($this->shop)->create(['name' => 'Iced latte']);
        $bun = Product::factory()->for($this->shop)->create(['name' => 'Bun']);

        $this->order('2026-12-12', '09:10', 30, $latte, 3);
        $fpx = $this->order('2026-12-12', '09:40', 10, $bun, 2, ['payment_method' => 'fpx']);
        Payment::create(['shop_id' => $this->shop->id, 'order_id' => $fpx->id, 'gateway' => 'billplz', 'ref' => 'b1', 'amount' => 10, 'status' => 'paid', 'method' => 'fpx']);
        $this->order('2026-12-05', '09:20', 20, $latte, 2);
        $this->order('2026-11-01', '12:00', 50, $bun, 5); // previous 30 days
        $this->order('2026-12-12', '10:00', 99, $bun, 1, ['status' => 'cancelled']); // not counted
        $c = Customer::factory()->create(['shop_id' => $this->shop->id]);
        Redemption::create(['customer_id' => $c->id, 'shop_id' => $this->shop->id, 'points_used' => 10, 'redemption_code' => 'ABC123', 'status' => 'completed', 'expires_at' => now()->addMinutes(5)]);

        Sanctum::actingAs($this->shop->user);
        $r = $this->getJson('/api/v1/shop/insights?range=30d')->assertOk()->json();

        $this->assertSame(60, (int) $r['kpis']['revenue']['value']);
        $this->assertSame(50, (int) $r['kpis']['revenue']['previous']);
        $this->assertSame(3, $r['kpis']['orders']['value']);
        $this->assertEquals(20, $r['kpis']['average_order']['value']);
        $this->assertEquals(33, $r['kpis']['paid_online']['share']);
        $this->assertEquals(33, $r['kpis']['paid_online']['fpx']);
        $this->assertSame(1, $r['kpis']['rewards_redeemed']['value']);
        $this->assertCount(30, $r['series']['current']);
        $this->assertEquals(40, end($r['series']['current'])['revenue']);
        $this->assertSame('Iced latte', $r['best_sellers'][0]['name']);
        $this->assertSame(5, $r['best_sellers'][0]['sold']);
        $this->assertEquals(83.3, $r['best_sellers'][0]['share']);
        // Saturday 9am: 3 orders over the 5 Saturdays in the 30 days.
        $this->assertSame(['day' => 5, 'hour' => 9, 'average' => 0.6], $r['busiest']['peak']);

        $today = $this->getJson('/api/v1/shop/insights?range=today')->assertOk()->json();
        $this->assertSame(2, $today['kpis']['orders']['value']);
        $this->assertCount(24, $today['series']['current']);
        $this->assertEquals(40, $today['series']['current'][9]['revenue']);

        $csv = $this->get('/api/v1/shop/insights/export?range=30d')->assertOk()->streamedContent();
        $this->assertStringContainsString('Order,"Business date"', $csv);
        $this->assertSame(4, substr_count(trim($csv), "\n") + 1); // header + 3
        $this->assertStringContainsString('3x Iced latte', $csv);
    }

    public function test_basic_plans_get_no_12_months_or_busiest_hours_and_cashiers_none(): void
    {
        app(SubscriptionService::class)->changePlan($this->shop, Plan::where('slug', 'starter')->first());
        Sanctum::actingAs($this->shop->user);
        $this->getJson('/api/v1/shop/insights')->assertOk()->assertJsonPath('insights', 'basic')->assertJsonPath('busiest', null);
        $this->getJson('/api/v1/shop/insights?range=12m')->assertForbidden();

        $cashier = ShopStaff::factory()->for($this->shop)->role('cashier')->create();
        Sanctum::actingAs($cashier->user);
        $this->getJson('/api/v1/shop/insights')->assertForbidden();
    }
}
