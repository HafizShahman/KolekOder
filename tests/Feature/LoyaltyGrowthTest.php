<?php

namespace Tests\Feature;

use App\Domain\Loyalty\StampService;
use App\Domain\Orders\OrderService;
use App\Domain\Orders\OrderStatus;
use App\Events\NewOrderReceived;
use App\Events\OrderStatusUpdated;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Promo;
use App\Models\Shop;
use App\Models\ShopStaff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LoyaltyGrowthTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private Product $product;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([NewOrderReceived::class, OrderStatusUpdated::class]);
        Carbon::setTestNow('2026-12-12 10:00:00'); // a Saturday
        $this->shop = Shop::factory()->create();
        $this->product = Product::factory()->for($this->shop)->create(['price' => 10]);
        $user = User::factory()->create(['role' => 'customer', 'birthday' => '1990-12-13']);
        $this->customer = Customer::factory()->create(['shop_id' => $this->shop->id, 'user_id' => $user->id, 'collect_points' => 0]);
    }

    private function order(int $qty = 2, array $extra = []): Order
    {
        return app(OrderService::class)->placeShopOrder($this->shop, [
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]],
            'customer_id' => $this->customer->id,
        ] + $extra);
    }

    private function complete(Order $order): Order
    {
        return app(OrderService::class)->changeStatus($order, OrderStatus::Completed);
    }

    public function test_tier_multiplier_and_weekend_promo_and_bonuses_stack(): void
    {
        $this->shop->loyaltyTiers()->createMany([
            ['name' => 'Member', 'min_stamps' => 0, 'multiplier' => 1],
            ['name' => 'Silver', 'min_stamps' => 2, 'multiplier' => 1.5],
        ]);
        $this->shop->promos()->createMany([
            ['name' => 'Double weekend', 'type' => 'multiplier', 'multiplier' => 2, 'weekdays' => [6, 7]],
            ['name' => 'Welcome', 'type' => 'first_order', 'bonus_stamps' => 5],
            ['name' => 'Birthday treat', 'type' => 'birthday', 'bonus_stamps' => 3],
            ['name' => 'Old promo', 'type' => 'bonus', 'bonus_stamps' => 50, 'ends_at' => now()->subDay()],
        ]);

        // First order: Member (×1), weekend ×2, first-order +5, birthday week +3 → 2×2+5+3 = 12.
        $first = $this->complete($this->order(2));
        $this->assertSame(12, $first->stamps_awarded);
        $this->assertSame(['Double weekend', 'Welcome', 'Birthday treat'], $first->promos_applied);

        // Now Silver (12 stamps this year): 2 × 1.5 × 2 = 6; no first-order or second birthday bonus.
        $second = $this->complete($this->order(2));
        $this->assertSame(6, $second->stamps_awarded);
        $this->assertSame(18, $this->customer->fresh()->collect_points);

        // Taking an order back out of completed removes exactly what it earned.
        app(OrderService::class)->changeStatus($first, OrderStatus::Ready);
        $this->assertSame(6, $this->customer->fresh()->collect_points);
    }

    public function test_recalculate_keeps_promo_stamps(): void
    {
        $this->shop->promos()->create(['name' => 'Bonus', 'type' => 'bonus', 'bonus_stamps' => 4]);
        $this->complete($this->order(1));
        $this->customer->update(['collect_points' => 0]);

        app(StampService::class)->recalculateAll();

        $this->assertSame(5, $this->customer->fresh()->collect_points);
    }

    public function test_voucher_takes_money_off_and_counts_uses(): void
    {
        $voucher = $this->shop->promos()->create([
            'name' => 'RM5 off', 'type' => 'voucher', 'code' => 'HELLO5', 'discount_type' => 'fixed', 'discount_value' => 5,
            'min_spend' => 15, 'max_uses' => 1,
        ]);

        $this->postJson("/api/public/shop/{$this->shop->initial}/vouchers/check", ['code' => 'hello5', 'subtotal' => 10])
            ->assertStatus(422)->assertJsonValidationErrors('voucher_code');
        $this->postJson("/api/public/shop/{$this->shop->initial}/vouchers/check", ['code' => 'hello5', 'subtotal' => 20])
            ->assertOk()->assertJsonPath('voucher.discount', 5);

        $order = $this->postJson('/api/public/orders', [
            'shop_id' => $this->shop->id, 'customer_name' => 'Siti', 'voucher_code' => 'HELLO5',
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
        ])->assertSuccessful()->json('order');

        $this->assertSame('15.00', $order['total_amount']);
        $this->assertSame('5.00', $order['discount_amount']);
        $this->assertSame(1, $voucher->fresh()->uses);

        // Used up.
        $this->postJson("/api/public/shop/{$this->shop->initial}/vouchers/check", ['code' => 'HELLO5', 'subtotal' => 20])
            ->assertStatus(422);

        // Cancelling gives the use back.
        app(OrderService::class)->changeStatus(Order::find($order['id']), OrderStatus::Cancelled);
        $this->assertSame(0, $voucher->fresh()->uses);
    }

    public function test_percent_voucher_on_counter_order(): void
    {
        $this->shop->promos()->create(['name' => '10%', 'type' => 'voucher', 'code' => 'TEN', 'discount_type' => 'percent', 'discount_value' => 10]);

        Sanctum::actingAs($this->shop->user);
        $this->postJson('/api/v1/shop/vouchers/check', ['code' => 'ten', 'subtotal' => 30])->assertOk()->assertJsonPath('voucher.discount', 3);

        $order = $this->order(3, ['voucher_code' => 'ten']);

        $this->assertSame('27.00', $order->total_amount);
        $this->assertSame('3.00', $order->discount_amount);
    }

    public function test_owner_manages_loyalty_settings_and_promos(): void
    {
        Sanctum::actingAs($this->shop->user);

        $this->putJson('/api/v1/shop/loyalty/reward', ['enabled' => true, 'redemption_threshold' => 8, 'redemption_reward' => 'Free coffee'])->assertOk();
        $this->putJson('/api/v1/shop/loyalty/tiers', ['tiers' => [
            ['name' => 'Member', 'min_stamps' => 0],
            ['name' => 'Gold', 'min_stamps' => 50, 'multiplier' => 1.5, 'perks' => 'Free upsize'],
        ]])->assertOk()->assertJsonCount(2, 'tiers');

        $promo = $this->postJson('/api/v1/shop/promos', [
            'name' => 'Double weekend', 'type' => 'multiplier', 'multiplier' => 2, 'weekdays' => [6, 7],
            'starts_at' => now()->addDay()->toDateTimeString(),
        ])->assertCreated()->assertJsonPath('promo.state', 'scheduled')->json('promo');

        $this->postJson('/api/v1/shop/promos', ['name' => 'Voucher', 'type' => 'voucher', 'code' => 'x y', 'discount_type' => 'fixed', 'discount_value' => 2])
            ->assertStatus(422)->assertJsonValidationErrors('code');

        $this->putJson("/api/v1/shop/promos/{$promo['id']}", ['is_active' => false])->assertOk()->assertJsonPath('promo.state', 'off');

        $this->getJson('/api/v1/shop/loyalty')->assertOk()
            ->assertJsonPath('reward.redemption_threshold', 8)
            ->assertJsonPath('tiers.1.name', 'Gold')
            ->assertJsonCount(1, 'promos')
            ->assertJsonStructure(['stats' => ['stamps_issued', 'redeemed', 'members', 'new_members', 'repeat_rate']]);

        $this->deleteJson("/api/v1/shop/promos/{$promo['id']}")->assertOk();
    }

    public function test_promos_are_private_to_their_shop_and_role(): void
    {
        $other = Shop::factory()->create();
        $promo = Promo::create(['shop_id' => $other->id, 'name' => 'Theirs', 'type' => 'bonus', 'bonus_stamps' => 1]);

        Sanctum::actingAs($this->shop->user);
        $this->putJson("/api/v1/shop/promos/{$promo->id}", ['name' => 'Mine'])->assertNotFound();
        $this->deleteJson("/api/v1/shop/promos/{$promo->id}")->assertNotFound();

        $cashier = ShopStaff::factory()->for($this->shop)->role('cashier')->create();
        Sanctum::actingAs($cashier->user);
        $this->getJson('/api/v1/shop/loyalty')->assertForbidden();
    }

    public function test_menu_shows_running_stamp_promos_only(): void
    {
        $this->shop->promos()->createMany([
            ['name' => 'Bonus day', 'type' => 'bonus', 'bonus_stamps' => 2],
            ['name' => 'Secret', 'type' => 'voucher', 'code' => 'SECRET', 'discount_type' => 'fixed', 'discount_value' => 1],
            ['name' => 'Weekdays', 'type' => 'multiplier', 'multiplier' => 2, 'weekdays' => [1, 2, 3, 4, 5]],
        ]);

        $this->getJson("/api/public/shop/{$this->shop->initial}")->assertOk()
            ->assertJsonCount(1, 'promos')->assertJsonPath('promos.0.name', 'Bonus day');
    }

    public function test_receipt_shows_stamps_earned_balance_and_voucher(): void
    {
        $this->shop->promos()->create(['name' => 'RM 2 off', 'type' => 'voucher', 'code' => 'TWO', 'discount_type' => 'fixed', 'discount_value' => 2]);
        $order = $this->complete($this->order(3, ['voucher_code' => 'two']));
        $order->forceFill(['tracking_token' => 'tok'])->save(); // counter orders have none; QR orders do

        $this->getJson("/api/v1/public/orders/{$order->id}?token={$order->tracking_token}")
            ->assertOk()
            ->assertJsonPath('order.stamps_awarded', 3)
            ->assertJsonPath('order.discount_amount', '2.00')
            ->assertJsonPath('order.voucher.code', 'TWO')
            ->assertJsonPath('stamps_balance', 3)
            ->assertJsonMissingPath('order.customer');
    }

    public function test_rewards_wallet_shows_tier_per_shop(): void
    {
        $this->shop->loyaltyTiers()->createMany([
            ['name' => 'Member', 'min_stamps' => 0, 'multiplier' => 1],
            ['name' => 'Gold', 'min_stamps' => 10, 'multiplier' => 1.5, 'perks' => 'Free upsize'],
        ]);
        $this->complete($this->order(4));

        Sanctum::actingAs($this->customer->user);
        $this->getJson('/api/v1/customer/rewards')->assertOk()
            ->assertJsonPath('rewards.0.tier.name', 'Member')
            ->assertJsonPath('rewards.0.next_tier', ['name' => 'Gold', 'stamps_to_go' => 6]);
    }
}
