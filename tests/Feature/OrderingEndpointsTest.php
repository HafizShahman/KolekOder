<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Shop;
use App\Models\ShopStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderingEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_sets_up_tables_and_customers_resolve_them(): void
    {
        $shop = Shop::factory()->create(['initial' => 'demo']);
        Sanctum::actingAs($shop->user);

        $this->putJson('/api/v1/shop/settings/ordering', ['tables_enabled' => true, 'pickup_scheduling_enabled' => true, 'pickup_slot_minutes' => 15])
            ->assertOk()->assertJsonPath('settings.tables_enabled', true);

        $this->postJson('/api/v1/shop/settings/tables', ['prefix' => 'T', 'from' => 1, 'count' => 3])
            ->assertCreated()->assertJsonCount(3, 'tables')->assertJsonPath('tables.0.label', 'T1');
        $this->postJson('/api/v1/shop/settings/tables', ['label' => 'T1'])->assertUnprocessable();
        $this->postJson('/api/v1/shop/settings/tables', ['label' => 'Patio'])->assertCreated();

        $table = $this->getJson('/api/v1/shop/settings/ordering')->json('tables.0');
        $this->assertStringEndsWith("/order/demo?table={$table['qr_token']}", $table['url']);

        $rotated = $this->postJson("/api/v1/shop/settings/tables/{$table['id']}/rotate")->assertOk()->json('table.qr_token');
        $this->assertNotSame($table['qr_token'], $rotated);

        $this->getJson("/api/v1/public/shop/demo/tables/{$table['qr_token']}")->assertUnprocessable();
        $this->getJson("/api/v1/public/shop/demo/tables/{$rotated}")->assertOk()->assertJsonPath('table.label', 'T1');
        $this->getJson('/api/v1/public/shop/demo/pickup-slots')->assertOk()->assertJsonStructure(['date', 'dates', 'slots']);
    }

    public function test_cashiers_can_read_tables_but_not_change_them(): void
    {
        $cashier = ShopStaff::factory()->create();
        Sanctum::actingAs($cashier->user);

        $this->getJson('/api/v1/shop/settings/ordering')->assertOk();
        $this->postJson('/api/v1/shop/settings/tables', ['label' => 'T9'])->assertForbidden();
    }

    public function test_shop_can_skip_the_preparing_step(): void
    {
        $shop = Shop::factory()->create(['initial' => 'solo']);
        Sanctum::actingAs($shop->user);

        $this->getJson('/api/v1/shop/settings/ordering')->assertOk()->assertJsonPath('settings.skip_preparing', false);
        $this->putJson('/api/v1/shop/settings/ordering', ['skip_preparing' => true])
            ->assertOk()->assertJsonPath('settings.skip_preparing', true);
        $this->getJson('/api/v1/shop/settings')->assertOk()->assertJsonPath('shop.skip_preparing', true);
        $this->getJson('/api/v1/public/shop/solo')->assertOk()->assertJsonPath('shop.skip_preparing', true);

        // New → Ready → Collected, with no Preparing time stamped.
        $order = Order::factory()->for($shop)->create(['status' => 'pending']);
        $this->patchJson("/api/v1/shop/orders/{$order->id}/status", ['status' => 'ready'])->assertOk();
        $this->patchJson("/api/v1/shop/orders/{$order->id}/status", ['status' => 'completed'])->assertOk();

        $order->refresh();
        $this->assertSame('completed', $order->status->value);
        $this->assertNull($order->preparing_at);
        $this->assertNotNull($order->ready_at);
        $this->assertNotNull($order->completed_at);
    }
}
