<?php

namespace Tests\Feature;

use App\Domain\Notifications\WebPushCrypto;
use App\Domain\Orders\OrderService;
use App\Domain\Orders\OrderStatus;
use App\Events\NewOrderReceived;
use App\Events\OrderStatusUpdated;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PushNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://push.example.net/send/abc';

    private int $pushStatus = 201;

    private Shop $shop;

    private User $user;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([NewOrderReceived::class, OrderStatusUpdated::class]);
        $keys = WebPushCrypto::generateVapidKeys();
        config(['webpush.public_key' => $keys['public'], 'webpush.private_key' => $keys['private'], 'webpush.subject' => 'mailto:test@example.com']);
        Http::fake(['push.example.net/*' => fn () => Http::response('', $this->pushStatus)]);

        $this->shop = Shop::factory()->create(['redemption_threshold' => 3, 'redemption_reward' => 'Free kopi']);
        $this->user = User::factory()->create(['role' => 'customer']);
        $this->customer = Customer::factory()->create(['shop_id' => $this->shop->id, 'user_id' => $this->user->id, 'collect_points' => 0]);

        Sanctum::actingAs($this->user);
        $this->postJson('/api/v1/push/subscriptions', [
            'endpoint' => self::ENDPOINT,
            'keys' => ['p256dh' => WebPushCrypto::generateVapidKeys()['public'], 'auth' => WebPushCrypto::b64e(random_bytes(16))],
        ])->assertCreated();
    }

    private function order(int $qty): Order
    {
        $product = Product::factory()->for($this->shop)->create(['price' => 5]);

        return app(OrderService::class)->placeShopOrder($this->shop, [
            'items' => [['product_id' => $product->id, 'quantity' => $qty]],
            'customer_id' => $this->customer->id,
        ]);
    }

    /** @return list<array> the decoded-ish requests sent to the push service */
    private function pushes(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->filter(fn (Request $r) => $r->url() === self::ENDPOINT)->values()->all();
    }

    public function test_order_ready_and_reward_unlocked_are_pushed_encrypted(): void
    {
        $orders = app(OrderService::class);
        $order = $this->order(3);
        $orders->changeStatus($order, OrderStatus::Ready);

        $this->assertCount(1, $this->pushes());
        $push = $this->pushes()[0];
        $this->assertSame('aes128gcm', $push->header('Content-Encoding')[0]);
        $this->assertStringStartsWith('vapid t=', $push->header('Authorization')[0]);
        $this->assertSame(65, ord($push->body()[20])); // header: salt(16) rs(4) idlen(1)=65

        // Collected: 3 stamps reach the 3-stamp reward.
        $orders->changeStatus($order, OrderStatus::Completed);
        $this->assertCount(2, $this->pushes());

        // The next order does not unlock it again (already past 3).
        $orders->changeStatus($next = $this->order(1), OrderStatus::Completed);
        $this->assertCount(2, $this->pushes());
    }

    public function test_promos_are_opt_in_and_preferences_are_saved(): void
    {
        Sanctum::actingAs($this->shop->user);
        $this->postJson('/api/v1/shop/promos', ['name' => 'Double Monday', 'type' => 'multiplier', 'multiplier' => 2])->assertCreated();
        $this->assertCount(0, $this->pushes());

        Sanctum::actingAs($this->user);
        $this->putJson('/api/v1/customer/preferences', [
            'phone' => '012-345 6789', 'birthday' => '1992-05-04', 'notifications' => ['promos' => true],
        ])->assertOk()
            ->assertJsonPath('user.phone', '012-345 6789')
            ->assertJsonPath('user.birthday', '1992-05-04')
            ->assertJsonPath('user.notifications', ['order_ready' => true, 'rewards' => true, 'promos' => true]);

        Sanctum::actingAs($this->shop->user);
        $this->postJson('/api/v1/shop/promos', ['name' => 'Bonus Friday', 'type' => 'bonus', 'bonus_stamps' => 2])->assertCreated();
        $this->postJson('/api/v1/shop/promos', ['name' => 'Voucher', 'type' => 'voucher', 'code' => 'X1', 'discount_type' => 'fixed', 'discount_value' => 1])->assertCreated();
        $this->assertCount(1, $this->pushes());
    }

    public function test_turned_off_kinds_and_missing_keys_send_nothing(): void
    {
        $this->putJson('/api/v1/customer/preferences', ['notifications' => ['order_ready' => false]])->assertOk();
        app(OrderService::class)->changeStatus($this->order(1), OrderStatus::Ready);
        $this->assertCount(0, $this->pushes());

        $this->putJson('/api/v1/customer/preferences', ['notifications' => ['order_ready' => true]])->assertOk();
        config(['webpush.private_key' => null]);
        app(OrderService::class)->changeStatus($this->order(1), OrderStatus::Ready);
        $this->assertCount(0, $this->pushes());
        $this->getJson('/api/v1/push/key')->assertJsonPath('enabled', false);
    }

    public function test_expired_subscriptions_are_removed_and_unsubscribe_works(): void
    {
        $this->pushStatus = 410; // the browser dropped the subscription
        app(OrderService::class)->changeStatus($this->order(1), OrderStatus::Ready);
        $this->assertSame(0, $this->user->pushSubscriptions()->count());

        $this->postJson('/api/v1/push/subscriptions', [
            'endpoint' => self::ENDPOINT,
            'keys' => ['p256dh' => WebPushCrypto::generateVapidKeys()['public'], 'auth' => 'abc'],
        ])->assertCreated();
        $this->deleteJson('/api/v1/push/subscriptions', ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertSame(0, $this->user->pushSubscriptions()->count());
        $this->postJson('/api/v1/push/subscriptions', ['endpoint' => 'http://insecure.test/x', 'keys' => ['p256dh' => 'a', 'auth' => 'b']])
            ->assertJsonValidationErrors('endpoint');
    }
}
