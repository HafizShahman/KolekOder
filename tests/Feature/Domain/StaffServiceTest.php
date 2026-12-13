<?php

namespace Tests\Feature\Domain;

use App\Domain\Orders\OrderService;
use App\Domain\Staff\ShopRole;
use App\Domain\Staff\StaffException;
use App\Domain\Staff\StaffService;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopStaff;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class StaffServiceTest extends TestCase
{
    use RefreshDatabase;

    private StaffService $staff;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->staff = app(StaffService::class);
        $this->shop = Shop::factory()->create();
    }

    public function test_a_new_shop_gives_its_owner_an_owner_membership(): void
    {
        $owner = $this->shop->user;

        $this->assertSame(ShopRole::Owner, $owner->membership->role);
        $this->assertTrue($owner->shop->is($this->shop));
    }

    public function test_invite_creates_a_pending_member_and_emails_a_link(): void
    {
        ['member' => $member, 'url' => $url] = $this->staff->invite($this->shop, 'Jason Tan', 'jason@example.com', ShopRole::Cashier);

        $this->assertSame(ShopStaff::INVITED, $member->status);
        $this->assertStringEndsWith('/invite/'.$member->invite_token, $url);
        $this->assertSame('shop', $member->user->role);
        $this->assertNull($member->user->fresh()->shop, 'an invited member has no shop until they accept');
        Notification::assertSentTo($member->user, StaffInvitation::class);
    }

    public function test_accepting_an_invite_sets_the_password_and_joins_the_shop(): void
    {
        ['member' => $member] = $this->staff->invite($this->shop, 'Jason', 'jason@example.com', ShopRole::Kitchen);

        $user = $this->staff->acceptInvite($this->staff->findInvite($member->invite_token), 'Jason Tan', 'secret-pass');

        $this->assertTrue($user->shop->is($this->shop));
        $this->assertSame('Jason Tan', $user->name);
        $this->assertSame(ShopStaff::ACTIVE, $member->fresh()->status);
        $this->assertNull($member->fresh()->invite_token);
        $this->assertNull($this->staff->findInvite('used-or-unknown'));
    }

    public function test_customer_emails_and_existing_staff_cannot_be_invited(): void
    {
        User::factory()->create(['email' => 'cust@example.com', 'role' => 'customer']);
        $other = Shop::factory()->create();

        $this->expectException(StaffException::class);
        try {
            $this->staff->invite($this->shop, 'C', 'cust@example.com', ShopRole::Cashier);
        } finally {
            $this->assertThrows(fn () => $this->staff->invite($this->shop, 'O', $other->user->email, ShopRole::Cashier), StaffException::class);
        }
    }

    public function test_seat_limit_counts_active_and_invited_members(): void
    {
        config(['kolekoder.staff_seats' => 2]); // owner + one

        $this->staff->invite($this->shop, 'A', 'a@example.com', ShopRole::Cashier);

        $this->assertThrows(fn () => $this->staff->invite($this->shop, 'B', 'b@example.com', ShopRole::Cashier), StaffException::class);
    }

    public function test_deactivate_revokes_tokens_and_owner_is_protected(): void
    {
        $member = ShopStaff::factory()->for($this->shop)->create();
        $member->user->createToken('t');

        $this->staff->deactivate($member);

        $this->assertSame(ShopStaff::INACTIVE, $member->fresh()->status);
        $this->assertSame(0, $member->user->tokens()->count());
        $this->assertNull($member->user->fresh()->shop);

        $this->staff->reactivate($member->fresh());
        $this->assertSame(ShopStaff::ACTIVE, $member->fresh()->status);

        $this->assertThrows(fn () => $this->staff->deactivate($this->shop->user->membership), StaffException::class);
        $this->assertThrows(fn () => $this->staff->changeRole($member, ShopRole::Owner), StaffException::class);
    }

    public function test_orders_record_who_handled_them(): void
    {
        $cashier = ShopStaff::factory()->for($this->shop)->create();
        $product = Product::factory()->for($this->shop)->create(['price' => 5]);
        $orders = app(OrderService::class);

        $counter = $orders->placeShopOrder($this->shop, ['items' => [['product_id' => $product->id, 'quantity' => 1]]], $cashier->user);
        $this->assertSame($cashier->user_id, $counter->handled_by);

        $qr = $orders->placeShopOrder($this->shop, ['items' => [['product_id' => $product->id, 'quantity' => 1]]]);
        $orders->changeStatus($qr, 'preparing', $cashier->user);
        $orders->changeStatus($qr, 'ready', $this->shop->user);
        $this->assertSame($cashier->user_id, $qr->fresh()->handled_by, 'the first person to move it keeps it');

        $listed = $this->staff->forShop($this->shop)->firstWhere('user_id', $cashier->user_id);
        $this->assertSame(2, $listed->orders_handled_30d);
    }
}
