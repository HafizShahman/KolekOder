<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlanAdminTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'system_owner']);
        Sanctum::actingAs($admin);

        return $admin;
    }

    public function test_starting_tiers_are_seeded_in_order(): void
    {
        $this->admin();

        $plans = $this->getJson('/api/v1/admin/plans')->assertOk()->json('plans');

        $this->assertSame(['solo', 'starter', 'pro', 'business'], array_column($plans, 'slug'));
        $this->assertSame(0, $plans[0]['limits']['staff_seats']);
        $this->assertFalse($plans[0]['limits']['kds']);
        $this->assertNull($plans[3]['limits']['staff_seats']);
        $this->assertSame(0, $plans[0]['shops_count']);
    }

    public function test_admin_creates_edits_and_deletes_a_plan(): void
    {
        $this->admin();

        $plan = $this->postJson('/api/admin/plans', [
            'name' => 'Pro',
            'price' => 120,
            'limits' => ['staff_seats' => 8, 'kds' => true, 'unknown' => 'x'],
        ])->assertCreated()->json('plan');

        $this->assertSame('pro-2', $plan['slug']);
        $this->assertSame(8, $plan['limits']['staff_seats']);
        $this->assertSame(1, $plan['limits']['outlets']);
        $this->assertArrayNotHasKey('unknown', $plan['limits']);
        $this->assertSame(4, $plan['sort_order']);

        $updated = $this->putJson("/api/admin/plans/{$plan['id']}", [
            'name' => 'Pro Plus',
            'is_active' => false,
            'limits' => ['audit_log' => true],
        ])->assertOk()->json('plan');

        $this->assertSame('Pro Plus', $updated['name']);
        $this->assertFalse($updated['is_active']);
        $this->assertTrue($updated['limits']['audit_log']);
        $this->assertSame(8, $updated['limits']['staff_seats']);

        $this->deleteJson("/api/admin/plans/{$plan['id']}")->assertOk();
        $this->assertDatabaseMissing('plans', ['id' => $plan['id']]);
    }

    public function test_a_plan_with_shops_cannot_be_deleted(): void
    {
        $this->admin();
        $plan = Plan::where('slug', 'solo')->first();
        $shop = Shop::factory()->create();
        $shop->forceFill(['plan_id' => $plan->id])->save();

        $this->deleteJson("/api/admin/plans/{$plan->id}")->assertStatus(422)->assertJsonValidationErrors('plan');
        $this->assertSame(1, $this->getJson('/api/admin/plans')->json('plans.0.shops_count'));
    }

    public function test_plans_can_be_reordered_and_validated(): void
    {
        $this->admin();
        $ids = Plan::orderBy('sort_order')->pluck('id')->reverse()->values()->all();

        $plans = $this->putJson('/api/admin/plans/reorder', ['ids' => $ids])->assertOk()->json('plans');
        $this->assertSame('business', $plans[0]['slug']);

        $this->postJson('/api/admin/plans', ['name' => '', 'price' => -1, 'limits' => ['insights' => 'some']])
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'price', 'limits.insights']);
    }

    public function test_only_the_platform_admin_can_manage_plans(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'shop']));

        $this->getJson('/api/admin/plans')->assertForbidden();
        $this->postJson('/api/admin/plans', ['name' => 'Free', 'price' => 0])->assertForbidden();
    }
}
