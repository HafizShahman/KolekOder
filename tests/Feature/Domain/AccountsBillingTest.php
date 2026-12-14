<?php

namespace Tests\Feature\Domain;

use App\Domain\Accounts\RegistrationService;
use App\Domain\Billing\SubscriptionService;
use App\Domain\Loyalty\CustomerDirectory;
use App\Domain\Loyalty\StampService;
use App\Domain\Orders\FavoriteOrderService;
use App\Models\Customer;
use App\Models\FavoriteOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountsBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_customer_and_shop(): void
    {
        $registration = app(RegistrationService::class);

        $customer = $registration->registerCustomer('Ali', 'ali@example.com', 'password123');
        $this->assertSame('customer', $customer->role);
        $this->assertTrue(Hash::check('password123', $customer->password));

        $shop = $registration->registerShop('Owner', 'owner@example.com', 'password123', 'Kopi', 'KOPI');
        $this->assertSame('shop', $shop->user->role);
        $this->assertTrue($shop->is_active);
        $this->assertSame('KOPI', $shop->initial);
    }

    public function test_subscription_record_and_history(): void
    {
        $shop = Shop::factory()->create();
        $billing = app(SubscriptionService::class);

        $billing->record($shop, ['amount' => 50, 'payment_date' => '2026-10-01', 'valid_until' => '2026-11-01']);
        $latest = $billing->record($shop, ['amount' => 50, 'payment_date' => '2026-11-01', 'valid_until' => '2026-12-01', 'notes' => 'Cash']);

        $this->assertSame('active', $latest->status);
        $this->assertSame([$latest->id], $billing->history($shop)->take(1)->pluck('id')->all());
        $this->assertNull($billing->history($shop)->last()->notes, 'notes are optional');
    }

    public function test_recalculate_all_rebuilds_balances_from_completed_orders(): void
    {
        $shop = Shop::factory()->create();
        $right = Customer::factory()->create(['shop_id' => $shop->id, 'collect_points' => 2]);
        $wrong = Customer::factory()->create(['shop_id' => $shop->id, 'collect_points' => 99]);
        Order::factory()->create(['shop_id' => $shop->id, 'customer_id' => $right->id, 'status' => 'completed', 'total_cups' => 2]);
        Order::factory()->create(['shop_id' => $shop->id, 'customer_id' => $wrong->id, 'status' => 'completed', 'total_cups' => 4]);
        Order::factory()->create(['shop_id' => $shop->id, 'customer_id' => $wrong->id, 'status' => 'pending', 'total_cups' => 7]);

        $this->assertSame(1, app(StampService::class)->recalculateAll());
        $this->assertSame(4, $wrong->fresh()->collect_points);
    }

    public function test_customer_directory_search_favourites_and_add(): void
    {
        $shop = Shop::factory()->create();
        $directory = app(CustomerDirectory::class);
        $ali = $directory->add($shop, ['name' => 'Ali', 'phone' => '0111']);
        $directory->add($shop, ['name' => 'Bob']);
        Customer::factory()->create(['name' => 'Ali elsewhere']);

        $latte = Product::factory()->create(['shop_id' => $shop->id, 'name' => 'Latte']);
        $tea = Product::factory()->create(['shop_id' => $shop->id, 'name' => 'Tea']);
        $order = Order::factory()->create(['shop_id' => $shop->id, 'customer_id' => $ali->id, 'status' => 'completed']);
        $order->items()->create(['product_id' => $latte->id, 'quantity' => 3, 'unit_price' => 1, 'subtotal' => 3]);
        $order->items()->create(['product_id' => $tea->id, 'quantity' => 1, 'unit_price' => 1, 'subtotal' => 1]);

        $found = $directory->search($shop, '0111');
        $this->assertSame(['Ali'], collect($found->items())->pluck('name')->all());
        $this->assertSame(1, $found->items()[0]->orders_count);
        $this->assertSame(2, $directory->search($shop, null)->total());
        $this->assertSame('Latte', $directory->favouriteItems($shop, [$ali->id])[$ali->id]);
    }

    public function test_favourites_snapshot_only_own_orders(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $customer = Customer::factory()->create(['user_id' => $user->id]);
        $product = Product::factory()->create(['shop_id' => $customer->shop_id, 'name' => 'Latte']);
        $order = Order::factory()->create(['shop_id' => $customer->shop_id, 'customer_id' => $customer->id]);
        $order->items()->create(['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 5, 'subtotal' => 10, 'variant' => 'Cold']);
        $someoneElses = Order::factory()->create();

        $favorites = app(FavoriteOrderService::class);
        $favorite = $favorites->save($user, $order->id, null);

        $this->assertSame('Order #'.$order->order_number, $favorite->name);
        $this->assertSame('Latte', $favorite->order_data[0]['product_name']);
        $this->assertSame('Cold', $favorite->order_data[0]['variant']);
        $this->assertNull($favorites->save($user, $someoneElses->id, 'Nope'));
        $this->assertTrue($favorites->belongsTo($user, $favorite));
        $this->assertFalse($favorites->belongsTo(User::factory()->create(), $favorite));
        $this->assertCount(1, $favorites->forUser($user));
        $this->assertFalse($favorites->hasCustomerProfile(User::factory()->create()));
        $this->assertInstanceOf(FavoriteOrder::class, $favorite);
    }
}
