<?php

namespace Tests\Feature;

use App\Domain\Audit\Audit;
use App\Domain\Billing\SubscriptionService;
use App\Domain\Catalog\StockService;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopStaff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_shop_changes_are_logged_with_who_did_them(): void
    {
        $shop = Shop::factory()->create();
        $owner = $shop->user;
        $product = Product::factory()->for($shop)->create(['name' => 'Fries', 'price' => 14, 'stock_qty' => 5]);
        Sanctum::actingAs($owner);

        $product->update(['price' => 15]);
        $product->update(['is_sold_out' => true]);
        app(StockService::class)->restore([$product->id => 2]); // order stock moves are not logged

        $customer = Customer::factory()->create(['shop_id' => $shop->id, 'name' => 'Aina', 'collect_points' => 3]);
        $this->postJson("/api/v1/shop/customers/{$customer->id}/adjust", ['amount' => 2, 'reason' => 'Missed stamp'])->assertOk();

        $order = Order::create(['shop_id' => $shop->id, 'order_number' => 'S-1029', 'type' => 'counter', 'status' => 'pending', 'total_amount' => 24, 'total_cups' => 1, 'business_date' => today(), 'payment_status' => 'paid', 'payment_method' => 'fpx']);
        $this->patchJson("/api/v1/shop/orders/{$order->id}/status", ['status' => 'cancelled'])->assertOk();

        $cashier = ShopStaff::factory()->for($shop)->role('cashier')->create();
        $this->putJson("/api/v1/shop/staff/{$cashier->id}", ['role' => 'manager'])->assertOk();

        app(SubscriptionService::class)->changePlan($shop, Plan::where('slug', 'pro')->first());

        $logs = AuditLog::orderBy('id')->get(['action', 'summary', 'actor_name', 'actor_role'])->toArray();
        $summaries = array_column($logs, 'summary', null);
        $this->assertContains('Fries: price RM 14.00 → RM 15.00', $summaries);
        $this->assertContains('Fries: on menu → sold out', $summaries);
        $this->assertContains('Aina: +2 stamps · Missed stamp', $summaries);
        $this->assertContains('#1029 · RM 24.00 · FPX', $summaries);
        $this->assertContains("{$cashier->user->name}: Cashier → Manager", $summaries);
        $this->assertTrue(collect($logs)->contains(fn ($l) => $l['action'] === 'updated plan' && str_starts_with($l['summary'], 'No plan → Pro')));
        $this->assertFalse(collect($summaries)->contains(fn ($s) => str_contains($s, 'stock')));
        $this->assertSame([$owner->name, 'Owner'], [$logs[1]['actor_name'], $logs[1]['actor_role']]); // [0] is the factory's 'created item', by System
        $this->assertSame('refund order', AuditLog::where('summary', '#1029 · RM 24.00 · FPX')->value('action'));
    }

    public function test_view_as_shop_logs_under_the_admin_and_admin_can_read_and_export(): void
    {
        $shop = Shop::factory()->create();
        $admin = User::factory()->create(['role' => 'system_owner', 'name' => 'Caman']);
        $product = Product::factory()->for($shop)->create(['name' => 'Combo set', 'price' => 14]);

        Sanctum::actingAs($admin);
        $token = $this->postJson("/api/v1/admin/tenants/{$shop->id}/impersonate", ['reason' => 'Support ticket #212'])
            ->assertOk()->assertJsonPath('user.id', $shop->user->id)->json('token');
        $this->app['auth']->forgetGuards();

        $as = fn () => $this->withHeader('Authorization', "Bearer {$token}");
        $as()->getJson('/api/v1/user')->assertJsonPath('user.impersonator.name', 'Caman');
        $as()->putJson("/api/v1/shop/settings/products/{$product->id}", ['name' => 'Combo set', 'price' => 15])->assertOk();
        $as()->putJson('/api/v1/shop/settings/password', ['current_password' => 'x', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])
            ->assertForbidden();

        $edit = AuditLog::where('action', 'updated item')->first();
        $this->assertSame(['Caman', 'Platform admin', $shop->user->id], [$edit->actor_name, $edit->actor_role, $edit->on_behalf_of]);

        $as()->postJson('/api/v1/impersonate/stop')->assertOk();
        $this->app['auth']->forgetGuards();
        $as()->getJson('/api/v1/user')->assertUnauthorized();

        Sanctum::actingAs($admin);
        $res = $this->getJson('/api/v1/admin/audit?shop_id='.$shop->id)->assertOk();
        $this->assertSame(['impersonate stop', 'updated item', 'impersonate start', 'created item'], array_column($res->json('logs.data'), 'action'));
        $this->assertSame('Support ticket #212', $res->json('logs.data.2.summary'));
        $this->getJson('/api/v1/admin/audit?action=updated+item')->assertJsonCount(1, 'logs.data');
        $csv = $this->get('/api/v1/admin/audit/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('Combo set: price RM 14.00 → RM 15.00', $csv);

        Sanctum::actingAs($shop->user);
        $this->getJson('/api/v1/admin/audit')->assertForbidden();
    }

    public function test_quietly_and_system_actor(): void
    {
        $shop = Shop::factory()->create();
        $audit = app(Audit::class);
        $audit->quietly(fn () => $audit->record('updated shop', 'hidden', $shop));
        $log = $audit->record('updated shop', 'From the scheduler', $shop);
        $this->assertSame(['System', 'Billing'], [$log->actor_name, $log->actor_role]);
        $this->assertSame(1, AuditLog::count());
    }
}
