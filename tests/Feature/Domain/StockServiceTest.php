<?php

namespace Tests\Feature\Domain;

use App\Domain\Catalog\OutOfStockException;
use App\Domain\Catalog\StockService;
use App\Domain\Orders\OrderService;
use App\Domain\Orders\OrderStatus;
use App\Events\NewOrderReceived;
use App\Events\OrderStatusUpdated;
use App\Events\ProductStockLow;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class StockServiceTest extends TestCase
{
    use RefreshDatabase;

    private StockService $stock;

    private OrderService $orders;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([NewOrderReceived::class, OrderStatusUpdated::class, ProductStockLow::class]);

        $this->stock = app(StockService::class);
        $this->orders = app(OrderService::class);
        $this->shop = Shop::factory()->create();
    }

    private function order(Product $product, int $qty, ?string $variant = null): array
    {
        return ['items' => [['product_id' => $product->id, 'quantity' => $qty, 'variant' => $variant]]];
    }

    public function test_untracked_product_sells_without_limit(): void
    {
        $product = Product::factory()->create(['shop_id' => $this->shop->id]);

        $this->orders->placeShopOrder($this->shop, $this->order($product, 50));

        $this->assertNull($product->fresh()->stock_qty);
        $this->assertFalse($product->fresh()->is_sold_out);
    }

    public function test_sold_out_product_is_refused_on_both_channels(): void
    {
        $product = Product::factory()->create(['shop_id' => $this->shop->id]);
        $this->stock->setSoldOut($product, true);

        foreach (['placeShopOrder', 'placePublicOrder'] as $method) {
            try {
                $data = $this->order($product, 1) + ['customer_name' => 'Ali'];
                $this->orders->{$method}($this->shop, $data);
                $this->fail("{$method} accepted a sold-out product");
            } catch (OutOfStockException $e) {
                $this->assertSame($product->id, $e->productId);
            }
        }
        $this->assertSame(0, $this->shop->orders()->count());
    }

    public function test_sold_out_variant_is_refused_but_other_variants_sell(): void
    {
        $product = Product::factory()->create(['shop_id' => $this->shop->id]);
        $iced = ProductVariant::factory()->create(['product_id' => $product->id, 'name' => 'Iced']);
        ProductVariant::factory()->create(['product_id' => $product->id, 'name' => 'Hot']);
        $this->stock->setVariantSoldOut($iced, true);

        $this->orders->placeShopOrder($this->shop, $this->order($product, 1, 'Hot'));

        $this->expectException(OutOfStockException::class);
        $this->orders->placeShopOrder($this->shop, $this->order($product, 1, 'Iced'));
    }

    public function test_orders_take_stock_and_sell_out_at_zero(): void
    {
        $product = Product::factory()->create(['shop_id' => $this->shop->id]);
        $this->stock->setStock($product, 3, 1);

        $this->orders->placeShopOrder($this->shop, $this->order($product, 2));
        $this->assertSame(1, $product->fresh()->stock_qty);
        Event::assertDispatched(ProductStockLow::class, 1);

        $this->orders->placeShopOrder($this->shop, $this->order($product, 1));
        $this->assertSame(0, $product->fresh()->stock_qty);
        $this->assertTrue($product->fresh()->is_sold_out);
        Event::assertDispatched(ProductStockLow::class, 2);
    }

    public function test_more_than_stock_is_refused_and_nothing_is_taken(): void
    {
        $product = Product::factory()->create(['shop_id' => $this->shop->id]);
        $this->stock->setStock($product, 2, null);

        try {
            $this->orders->placeShopOrder($this->shop, ['items' => [
                ['product_id' => $product->id, 'quantity' => 1],
                ['product_id' => $product->id, 'quantity' => 2],
            ]]);
            $this->fail('Oversold');
        } catch (OutOfStockException $e) {
            $this->assertSame('Only 2 '.$product->name.' left.', $e->getMessage());
        }

        $this->assertSame(2, $product->fresh()->stock_qty);
        $this->assertSame(0, $this->shop->orders()->count());
    }

    public function test_cancelling_returns_stock_and_reopening_takes_it_again(): void
    {
        $product = Product::factory()->create(['shop_id' => $this->shop->id]);
        $this->stock->setStock($product, 2, null);
        $order = $this->orders->placeShopOrder($this->shop, $this->order($product, 2));
        $this->assertTrue($product->fresh()->is_sold_out);

        $this->orders->changeStatus($order, OrderStatus::Cancelled);
        $this->assertSame(2, $product->fresh()->stock_qty);
        $this->assertFalse($product->fresh()->is_sold_out);

        $this->orders->changeStatus($order, OrderStatus::Pending);
        $this->assertSame(0, $product->fresh()->stock_qty);
    }

    public function test_restocking_clears_sold_out_and_low_stock_lists_tracked_items(): void
    {
        $low = Product::factory()->create(['shop_id' => $this->shop->id]);
        $fine = Product::factory()->create(['shop_id' => $this->shop->id]);
        $out = Product::factory()->create(['shop_id' => $this->shop->id]);
        $this->stock->setStock($low, 2, 5);
        $this->stock->setStock($fine, 20, 5);
        $this->stock->setStock($out, 0, null);

        $this->assertEqualsCanonicalizing([$low->id, $out->id], $this->stock->lowStock($this->shop)->pluck('id')->all());
        $this->assertTrue($low->fresh()->isLowStock());

        $this->stock->setStock($out, 10, null);
        $this->assertFalse($out->fresh()->is_sold_out);
    }
}
