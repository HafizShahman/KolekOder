<?php

namespace Tests\Feature;

use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShopClosuresTest extends TestCase
{
    use RefreshDatabase;

    public function test_closures_override_weekly_hours_and_pickup_slots(): void
    {
        Carbon::setTestNow('2026-12-20 09:00:00');
        $hours = collect(range(0, 6))->map(fn ($d) => ['day' => $d, 'is_closed' => false, 'start_time' => '08:00', 'end_time' => '20:00'])->all();
        $shop = Shop::factory()->create(['operation_hours' => $hours, 'pickup_scheduling_enabled' => true]);

        Sanctum::actingAs($shop->user);
        $this->postJson('/api/v1/shop/settings', [
            'shop_name' => $shop->shop_name,
            'phone' => '012-3456789',
            'closures' => json_encode([
                ['date' => '2027-01-01', 'note' => 'New Year', 'start_time' => '10:00', 'end_time' => '16:00'],
                ['date' => '2026-12-25', 'note' => 'Christmas Day'],
                ['date' => '2026-12-01', 'note' => 'Past, dropped'],
                ['date' => 'nope'],
            ]),
        ])->assertOk()
            ->assertJsonPath('shop.phone', '012-3456789')
            ->assertJsonPath('shop.closures', [
                ['date' => '2026-12-25', 'note' => 'Christmas Day'],
                ['date' => '2027-01-01', 'note' => 'New Year', 'start_time' => '10:00', 'end_time' => '16:00'],
            ]);

        $shop->refresh();
        $this->assertTrue($shop->isClosed(Carbon::parse('2026-12-25 12:00')));
        $this->assertFalse($shop->isClosed(Carbon::parse('2026-12-24 12:00')));
        $this->assertTrue($shop->isClosed(Carbon::parse('2027-01-01 09:00')));
        $this->assertFalse($shop->isClosed(Carbon::parse('2027-01-01 12:00')));

        // No pickup slots on Christmas Day.
        $this->getJson("/api/v1/public/shop/{$shop->initial}/pickup-slots?date=2026-12-25")->assertOk()->assertJsonCount(0, 'slots');
        $this->getJson("/api/v1/public/shop/{$shop->initial}")->assertJsonPath('shop.closures.0.date', '2026-12-25');
    }
}
