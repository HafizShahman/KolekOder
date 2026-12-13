<?php

namespace Tests\Feature;

use App\Domain\Orders\OrderService;
use App\Domain\Payments\BillplzGateway;
use App\Domain\Payments\PaymentService;
use App\Events\NewOrderReceived;
use App\Events\OrderStatusUpdated;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopPaymentAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OnlinePaymentTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'S-s7b4yWpp9h7rrkNM1i3Z_g';

    private Shop $shop;

    private Product $product;

    private bool $billPaid = false;

    private int $bills = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([NewOrderReceived::class, OrderStatusUpdated::class]);
        config(['app.frontend_url' => 'https://app.test']);
        $this->shop = Shop::factory()->create();
        $this->product = Product::factory()->for($this->shop)->create(['price' => 12.5, 'stock_qty' => 10]);

        Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url, '/v3/collections/')) {
                return Http::response(['id' => 'col1']);
            }
            if ($request->method() === 'POST' && str_ends_with($url, '/v3/bills')) {
                $id = 'bill'.(++$this->bills);

                return Http::response(['id' => $id, 'url' => "https://www.billplz-sandbox.com/bills/{$id}", 'paid' => false, 'state' => 'due']);
            }
            if ($request->method() === 'GET' && str_contains($url, '/v3/bills/')) {
                return Http::response(['id' => basename($url), 'url' => 'x', 'paid' => $this->billPaid, 'state' => $this->billPaid ? 'paid' : 'due']);
            }

            return Http::response([], 200);
        });
    }

    private function connect(): void
    {
        ShopPaymentAccount::create(['shop_id' => $this->shop->id, 'api_key' => 'secret-api', 'x_signature_key' => self::KEY, 'collection_id' => 'col1', 'sandbox' => true]);
    }

    private function placeOnline(): array
    {
        return $this->postJson('/api/v1/public/orders', [
            'shop_id' => $this->shop->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'customer_name' => 'Aina',
            'customer_phone' => '012-345 6789',
            'payment' => 'fpx',
        ])->assertOk()->json();
    }

    private function signed(array $params): array
    {
        return $params + ['x_signature' => BillplzGateway::signature($params, self::KEY)];
    }

    public function test_billplz_x_signature_matches_the_documented_example(): void
    {
        // Billplz API docs, X Signature Redirect URL example.
        $params = ['billplzid' => 'zq0tm2wc', 'billplzpaid' => 'true', 'billplzpaid_at' => '2018-09-27 15:15:09 +0800'];
        $this->assertSame('4aab095fe5a39b1d534500988f9a0cb085cd1b6d5bbb55dd4e02ea6fa102b47b', BillplzGateway::signature($params, self::KEY));
    }

    public function test_online_order_is_held_until_billplz_confirms_payment(): void
    {
        $this->connect();
        $res = $this->placeOnline();

        $this->assertStringContainsString('billplz-sandbox.com/bills/bill1', $res['payment_url']);
        $order = Order::findOrFail($res['order']['id']);
        $this->assertSame('awaiting', $order->payment_status);
        $this->assertSame(8, $this->product->fresh()->stock_qty);
        Event::assertNotDispatched(NewOrderReceived::class);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v3/bills') && $r['amount'] === 2500 && $r['mobile'] === '60123456789');

        // The shop does not see it yet.
        Sanctum::actingAs($this->shop->user);
        $this->getJson('/api/v1/shop/orders')->assertOk()->assertJsonCount(0, 'orders.data');

        // A forged callback is refused.
        $payment = Payment::firstOrFail();
        $this->post("/api/v1/payments/billplz/{$payment->id}/callback", ['id' => 'bill1', 'paid' => 'true', 'x_signature' => 'nope'])->assertForbidden();
        $this->assertSame('awaiting', $order->fresh()->payment_status);

        // The real one releases the order to the shop, once.
        $body = $this->signed(['id' => 'bill1', 'collection_id' => 'col1', 'paid' => 'true', 'state' => 'paid', 'amount' => '2500', 'paid_amount' => '2500', 'paid_at' => '2026-12-13 10:00:00 +0800']);
        $this->post("/api/v1/payments/billplz/{$payment->id}/callback", $body)->assertOk();
        $this->post("/api/v1/payments/billplz/{$payment->id}/callback", $body)->assertOk();

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('fpx', $order->payment_method);
        $this->assertNotNull($order->paid_at);
        $this->assertSame('paid', $payment->fresh()->status);
        Event::assertDispatchedTimes(NewOrderReceived::class, 1);
        $this->getJson('/api/v1/shop/orders')->assertOk()->assertJsonCount(1, 'orders.data');
    }

    public function test_customer_return_is_verified_and_lands_on_tracking(): void
    {
        $this->connect();
        $res = $this->placeOnline();
        $payment = Payment::firstOrFail();

        $data = ['id' => 'bill1', 'paid' => 'true', 'paid_at' => '2026-12-13 10:00:00 +0800'];
        $flat = [];
        foreach ($data as $k => $v) {
            $flat['billplz'.$k] = $v;
        }
        $query = http_build_query(['billplz' => $data + ['x_signature' => BillplzGateway::signature($flat, self::KEY)]]);

        $this->get("/api/v1/payments/billplz/{$payment->id}/return?{$query}")
            ->assertRedirect("https://app.test/order/{$this->shop->initial}/status/{$res['order']['id']}?payment=paid");
        $this->assertSame('paid', Order::find($res['order']['id'])->payment_status);

        // Tampered return: not paid, customer told so.
        $this->connect2ndOrder();
    }

    private function connect2ndOrder(): void
    {
        $res = $this->placeOnline();
        $payment = Payment::latest('id')->first();
        $query = http_build_query(['billplz' => ['id' => $payment->ref, 'paid' => 'true', 'x_signature' => str_repeat('0', 64)]]);
        $this->get("/api/v1/payments/billplz/{$payment->id}/return?{$query}")->assertRedirect("https://app.test/order/{$this->shop->initial}/status/{$res['order']['id']}?payment=unpaid");
    }

    public function test_unpaid_online_orders_expire_and_give_stock_back_but_late_payments_are_kept(): void
    {
        $this->connect();
        $first = $this->placeOnline();
        $this->travel(31)->minutes();

        app(PaymentService::class)->expireStale(app(OrderService::class));
        $order = Order::find($first['order']['id']);
        $this->assertSame('cancelled', $order->status->value);
        $this->assertSame(10, $this->product->fresh()->stock_qty);
        $this->assertSame('cancelled', Payment::first()->status);

        // Paid on Billplz but the callback never came: the check keeps it.
        $second = $this->placeOnline();
        $this->travel(31)->minutes();
        $this->billPaid = true;
        app(PaymentService::class)->expireStale(app(OrderService::class));
        $this->assertSame('paid', Order::find($second['order']['id'])->payment_status);
        $this->assertSame('pending', Order::find($second['order']['id'])->status->value);
    }

    public function test_payment_choices_follow_shop_settings(): void
    {
        // No Billplz: online is refused, counter works.
        $this->postJson('/api/v1/public/orders', [
            'shop_id' => $this->shop->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'customer_name' => 'A', 'payment' => 'fpx',
        ])->assertUnprocessable()->assertJsonValidationErrors('payment');
        $this->getJson("/api/v1/public/shop/{$this->shop->initial}")->assertJsonPath('payments', ['online' => false, 'counter' => true]);

        // Owner connects Billplz (verified) and turns off pay at counter.
        Sanctum::actingAs($this->shop->user);
        $this->putJson('/api/v1/shop/settings/payments', ['pay_at_counter' => false])->assertUnprocessable();
        $this->putJson('/api/v1/shop/settings/payments', [
            'online' => ['api_key' => 'secret-api-1234', 'x_signature_key' => self::KEY, 'collection_id' => 'col1', 'sandbox' => true],
        ])->assertOk()->assertJsonPath('online.connected', true)->assertJsonPath('online.api_key_hint', '••••1234')->assertJsonMissingPath('online.api_key');
        $this->putJson('/api/v1/shop/settings/payments', ['pay_at_counter' => false])->assertOk()->assertJsonPath('pay_at_counter', false);

        // Keys are stored encrypted.
        $this->assertStringNotContainsString('secret-api', \DB::table('shop_payment_accounts')->value('api_key'));

        $this->getJson("/api/v1/public/shop/{$this->shop->initial}")->assertJsonPath('payments', ['online' => true, 'counter' => false]);
        $this->postJson('/api/v1/public/orders', [
            'shop_id' => $this->shop->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'customer_name' => 'A', 'payment' => 'counter',
        ])->assertUnprocessable();
    }

    public function test_cancelling_a_paid_online_order_marks_the_payment_refunded(): void
    {
        $this->connect();
        $this->placeOnline();
        $payment = Payment::firstOrFail();
        app(PaymentService::class)->markPaid($payment);

        Sanctum::actingAs($this->shop->user);
        $this->patchJson("/api/v1/shop/orders/{$payment->order_id}/status", ['status' => 'cancelled'])->assertOk();
        $this->assertSame('refunded', $payment->fresh()->status);
        $this->assertSame('refunded', Order::find($payment->order_id)->payment_status);
    }
}
