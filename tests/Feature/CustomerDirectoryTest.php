<?php

namespace Tests\Feature;

use App\Domain\Loyalty\StampService;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Shop;
use App\Models\ShopStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private Customer $aina;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = Shop::factory()->create();
        $this->aina = Customer::factory()->for($this->shop)->create(['name' => 'Aina', 'phone' => '0123456789', 'collect_points' => 5]);
        $old = Order::factory()->for($this->shop)->create(['customer_id' => $this->aina->id, 'status' => 'completed', 'total_cups' => 5, 'total_amount' => 20]);
        $recent = Order::factory()->for($this->shop)->create(['customer_id' => $this->aina->id, 'status' => 'completed', 'total_cups' => 0, 'total_amount' => 10]);
        // Back-date after creation (order numbers are sequenced per day).
        Order::whereKey($old->id)->update(['created_at' => now()->subDays(40)]);
        Order::whereKey($recent->id)->update(['created_at' => now()->subDays(2)]);
        Customer::factory()->for($this->shop)->create(['name' => 'Old Friend']);
    }

    public function test_list_has_visits_spend_last_visit_filters_and_summary(): void
    {
        Sanctum::actingAs($this->shop->user);

        $this->getJson('/api/v1/shop/customers?search=Aina')->assertOk()
            ->assertJsonPath('customers.data.0.visits', 2)
            ->assertJsonPath('customers.data.0.total_spent', fn ($v) => (float) $v === 30.0)
            ->assertJsonPath('summary.members', 2);

        $this->getJson('/api/v1/shop/customers?visited=7d')->assertOk()->assertJsonCount(1, 'customers.data');
        $this->getJson('/api/v1/shop/customers?visited=lapsed')->assertOk()->assertJsonCount(1, 'customers.data')
            ->assertJsonPath('customers.data.0.name', 'Old Friend');
    }

    public function test_detail_history_and_adjustments(): void
    {
        Sanctum::actingAs($this->shop->user);

        $this->postJson("/api/v1/shop/customers/{$this->aina->id}/adjust", ['amount' => -9, 'reason' => 'Oops'])
            ->assertUnprocessable()->assertJsonValidationErrors('amount');

        $this->postJson("/api/v1/shop/customers/{$this->aina->id}/adjust", ['amount' => 3, 'reason' => 'Birthday bonus'])
            ->assertOk()
            ->assertJsonPath('customer.collect_points', 8)
            ->assertJsonPath('history.0.type', 'adjustment')
            ->assertJsonPath('history.0.amount', 3);

        $this->getJson("/api/v1/shop/customers/{$this->aina->id}")->assertOk()
            ->assertJsonCount(3, 'history')
            ->assertJsonPath('customer.visits', 2);

        // Rebuilding balances keeps manual adjustments.
        app(StampService::class)->recalculateAll();
        $this->assertSame(8, $this->aina->fresh()->collect_points);
    }

    public function test_cashier_cannot_adjust_and_other_shops_are_hidden(): void
    {
        $cashier = ShopStaff::factory()->for($this->shop)->role('cashier')->create();
        Sanctum::actingAs($cashier->user);
        $this->getJson("/api/v1/shop/customers/{$this->aina->id}")->assertOk();
        $this->postJson("/api/v1/shop/customers/{$this->aina->id}/adjust", ['amount' => 1, 'reason' => 'x'])->assertForbidden();
        $this->get('/api/v1/shop/customers/export')->assertForbidden();

        $other = Shop::factory()->create();
        Sanctum::actingAs($other->user);
        $this->getJson("/api/v1/shop/customers/{$this->aina->id}")->assertNotFound();
    }

    public function test_export_csv(): void
    {
        Sanctum::actingAs($this->shop->user);
        $csv = $this->get('/api/v1/shop/customers/export')->assertOk()->streamedContent();

        $this->assertStringContainsString('Name,Phone,Stamps', $csv);
        $this->assertStringContainsString('Aina,0123456789,5,2,30.00', $csv);
    }
}
