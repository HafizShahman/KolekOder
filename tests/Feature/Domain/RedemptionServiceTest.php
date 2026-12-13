<?php

namespace Tests\Feature\Domain;

use App\Domain\Loyalty\RedemptionException;
use App\Domain\Loyalty\RedemptionService;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Redemption;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RedemptionServiceTest extends TestCase
{
    use RefreshDatabase;

    private RedemptionService $service;

    private Shop $shop;

    private User $user;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(RedemptionService::class);
        $this->shop = Shop::factory()->create(['redemption_threshold' => 10]);
        $this->user = User::factory()->create(['role' => 'customer']);
        $this->customer = Customer::factory()->create([
            'shop_id' => $this->shop->id, 'user_id' => $this->user->id, 'collect_points' => 12,
        ]);
    }

    public function test_issue_creates_a_six_character_code_valid_for_thirty_minutes(): void
    {
        $this->freezeSecond();
        $redemption = $this->service->issue($this->user, $this->shop);

        $this->assertMatchesRegularExpression('/^[0-9A-F]{6}$/', $redemption->redemption_code);
        $this->assertSame('pending', $redemption->status);
        $this->assertSame(10, $redemption->points_used);
        $this->assertTrue($redemption->expires_at->equalTo(now()->addMinutes(30)));
        $this->assertSame(12, $this->customer->fresh()->collect_points, 'stamps are spent on apply, not issue');
    }

    public function test_issuing_again_expires_the_previous_code(): void
    {
        $first = $this->service->issue($this->user, $this->shop);
        $second = $this->service->issue($this->user, $this->shop);

        $this->assertSame('expired', $first->fresh()->status);
        $this->assertSame('pending', $second->status);
    }

    public function test_issue_rejects_shop_without_rewards(): void
    {
        $this->shop->update(['redemption_threshold' => null]);

        $this->expectExceptionObject(new RedemptionException('This shop has not enabled point redemption.'));
        $this->service->issue($this->user, $this->shop);
    }

    public function test_issue_rejects_user_without_loyalty_record(): void
    {
        $this->expectExceptionObject(new RedemptionException('You have no loyalty record at this shop.'));
        $this->service->issue(User::factory()->create(['role' => 'customer']), $this->shop);
    }

    public function test_issue_rejects_insufficient_stamps(): void
    {
        $this->customer->update(['collect_points' => 9]);

        $this->expectExceptionObject(new RedemptionException('You need 10 points to redeem. You have 9.'));
        $this->service->issue($this->user, $this->shop);
    }

    public function test_find_usable_ignores_case_and_skips_used_expired_or_other_shop_codes(): void
    {
        Redemption::factory()->create(['shop_id' => $this->shop->id, 'customer_id' => $this->customer->id, 'redemption_code' => 'AAA111']);
        Redemption::factory()->expired()->create(['shop_id' => $this->shop->id, 'customer_id' => $this->customer->id, 'redemption_code' => 'BBB222']);
        Redemption::factory()->create(['shop_id' => $this->shop->id, 'customer_id' => $this->customer->id, 'redemption_code' => 'CCC333', 'status' => 'used']);
        Redemption::factory()->create(['redemption_code' => 'DDD444']);

        $this->assertNotNull($this->service->findUsable($this->shop, ' aaa111 '));
        $this->assertNull($this->service->findUsable($this->shop, 'BBB222'));
        $this->assertNull($this->service->findUsable($this->shop, 'CCC333'));
        $this->assertNull($this->service->findUsable($this->shop, 'DDD444'));
    }

    public function test_apply_spends_stamps_and_links_order(): void
    {
        $order = Order::factory()->create(['shop_id' => $this->shop->id]);
        $redemption = $this->service->issue($this->user, $this->shop);

        $applied = $this->service->apply($redemption, $order->id);

        $this->assertSame('used', $applied->status);
        $this->assertSame($order->id, $applied->order_id);
        $this->assertSame(2, $applied->customer->collect_points);
        $this->assertNull($this->service->findUsable($this->shop, $applied->redemption_code), 'a code works once');
    }

    public function test_apply_never_leaves_negative_stamps(): void
    {
        $redemption = Redemption::factory()->create([
            'shop_id' => $this->shop->id, 'customer_id' => $this->customer->id, 'points_used' => 50,
        ]);

        $this->assertSame(0, $this->service->apply($redemption)->customer->collect_points);
    }

    public function test_for_user_lists_only_own_redemptions(): void
    {
        $this->service->issue($this->user, $this->shop);
        Redemption::factory()->create();

        $this->assertCount(1, $this->service->forUser($this->user));
    }
}
