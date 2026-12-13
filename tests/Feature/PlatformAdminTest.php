<?php

namespace Tests\Feature;

use App\Domain\Billing\SubscriptionService;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_tenants_detail_grace_and_reminder(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-12-12 10:00:00');
        $subs = app(SubscriptionService::class);
        $pro = Plan::where('slug', 'pro')->first();

        $paying = Shop::factory()->create(['shop_name' => 'Roti Rumah', 'business_type' => 'bakery_cafe']);
        $subs->changePlan($paying, $pro, startTrial: false);
        $subs->markInvoicePaid($subs->issue($paying, today()->subDays(5)));

        $overdue = Shop::factory()->create(['shop_name' => 'Burger Sempoi', 'business_type' => 'food_beverage']);
        $subs->changePlan($overdue, $pro);
        $overdue->update(['trial_ends_at' => today()->subDays(3)]);

        $trial = Shop::factory()->create(['shop_name' => 'Kopi Pagi']);
        $subs->changePlan($trial, $pro);

        Order::create(['shop_id' => $paying->id, 'order_number' => 'R-1', 'type' => 'counter', 'status' => 'completed', 'total_amount' => 30, 'total_cups' => 1, 'business_date' => today()]);

        Sanctum::actingAs(User::factory()->create(['role' => 'system_owner']));

        $o = $this->getJson('/api/v1/admin/overview')->assertOk()->json();
        $this->assertSame(3, $o['kpis']['active_shops']);
        $this->assertEquals((float) $pro->price * 2, $o['kpis']['mrr']); // Roti Rumah + Burger Sempoi (in grace)
        $this->assertSame(1, $o['kpis']['on_trial']);
        $this->assertSame(1, $o['kpis']['overdue']);
        $this->assertEquals(30, $o['kpis']['gmv_30d']);
        $this->assertCount(12, $o['mrr_series']);
        $this->assertSame(['Burger Sempoi', 'past_due'], [$o['needs_attention'][0]['name'], $o['needs_attention'][0]['status']]);
        $this->assertSame('Bakery & café', collect($o['by_type'])->firstWhere('type', 'bakery_cafe')['label']);

        $this->getJson('/api/v1/admin/shops?billing=past_due')->assertOk()
            ->assertJsonCount(1, 'tenants.data')->assertJsonPath('tenants.data.0.name', 'Burger Sempoi');
        $this->getJson('/api/v1/admin/shops?search=roti')->assertJsonPath('tenants.data.0.renews.label', 'Renews')
            ->assertJsonPath('tenants.data.0.orders_30d', 1);
        $this->assertStringContainsString('Burger Sempoi', $this->get('/api/v1/admin/shops/export')->streamedContent());

        $this->postJson("/api/v1/admin/shops/{$overdue->id}/grace", ['days' => 7])->assertOk()
            ->assertJsonPath('billing.grace_until', today()->subDays(3)->addDays(7)->addDays(7)->toDateString());
        $this->postJson("/api/v1/admin/shops/{$overdue->id}/remind")->assertOk();
        $this->postJson("/api/v1/admin/shops/{$paying->id}/grace", ['days' => 7])->assertStatus(422);

        $d = $this->getJson("/api/v1/admin/shops/{$overdue->id}")->assertOk()->json();
        $this->assertSame('past_due', $d['billing']['status']);
        $this->assertSame('Food & beverage', $d['shop']['type']);
        $this->assertCount(1, $d['invoices']);
        $this->assertSame(['updated plan', 'updated plan', 'updated plan'], array_column($d['activity'], 'action'));

        $this->putJson("/api/v1/admin/shops/{$trial->id}/type", ['business_type' => 'retail'])->assertOk();
        $this->assertSame('retail', $trial->fresh()->business_type);
    }
}
