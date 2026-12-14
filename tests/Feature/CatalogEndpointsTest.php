<?php

namespace Tests\Feature;

use App\Events\NewOrderReceived;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CatalogEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = Shop::factory()->create();
        Sanctum::actingAs($this->shop->user);
    }

    public function test_categories_can_be_managed_and_assigned(): void
    {
        $coffee = $this->postJson('/api/v1/shop/settings/categories', ['name' => 'Coffee'])->assertCreated()->json('category.id');
        $tea = $this->postJson('/api/v1/shop/settings/categories', ['name' => 'Tea'])->assertCreated()->json('category.id');

        $this->putJson('/api/v1/shop/settings/categories/reorder', ['category_ids' => [$tea, $coffee]])->assertOk();
        $this->putJson("/api/v1/shop/settings/categories/{$tea}", ['name' => 'Teas'])->assertOk()->assertJsonPath('category.name', 'Teas');

        $this->postJson('/api/v1/shop/settings/products', ['name' => 'Latte', 'price' => 9, 'category_id' => $coffee])
            ->assertCreated()->assertJsonPath('product.category_id', $coffee);

        $this->getJson('/api/v1/shop/settings/categories')
            ->assertOk()
            ->assertJsonPath('categories.0.name', 'Teas')
            ->assertJsonPath('categories.1.products_count', 1);

        $this->deleteJson("/api/v1/shop/settings/categories/{$coffee}")->assertOk();
        $this->assertNull(Product::firstWhere('name', 'Latte')->category_id);
    }

    public function test_another_shops_category_is_refused(): void
    {
        $other = Category::factory()->create();

        $this->putJson("/api/v1/shop/settings/categories/{$other->id}", ['name' => 'X'])->assertForbidden();
        $this->postJson('/api/v1/shop/settings/products', ['name' => 'Latte', 'price' => 9, 'category_id' => $other->id])
            ->assertUnprocessable()->assertJsonValidationErrors('category_id');
    }

    public function test_stock_and_sold_out_endpoints(): void
    {
        $product = Product::factory()->create(['shop_id' => $this->shop->id]);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'name' => 'Iced']);

        $this->patchJson("/api/v1/shop/settings/products/{$product->id}/stock", ['stock_qty' => 3, 'low_stock_threshold' => 5])
            ->assertOk()->assertJsonPath('product.stock_qty', 3);
        $this->getJson('/api/v1/shop/stock/low')->assertOk()->assertJsonPath('products.0.id', $product->id);

        $this->patchJson("/api/v1/shop/settings/products/{$product->id}/variants/{$variant->id}/sold-out", ['is_sold_out' => true])
            ->assertOk()->assertJsonPath('variant.is_sold_out', true);

        $this->patchJson("/api/v1/shop/settings/products/{$product->id}/stock", ['is_sold_out' => true])
            ->assertOk()->assertJsonPath('product.is_sold_out', true);

        $foreign = Product::factory()->create();
        $this->patchJson("/api/v1/shop/settings/products/{$foreign->id}/stock", ['is_sold_out' => true])->assertForbidden();
    }

    public function test_public_menu_shows_sold_out_items_and_refuses_ordering_them(): void
    {
        Event::fake([NewOrderReceived::class]);
        Category::factory()->create(['shop_id' => $this->shop->id, 'name' => 'Coffee']);
        $product = Product::factory()->create(['shop_id' => $this->shop->id, 'is_sold_out' => true]);

        $this->getJson("/api/v1/public/shop/{$this->shop->initial}/products")
            ->assertOk()
            ->assertJsonPath('products.0.is_sold_out', true)
            ->assertJsonPath('categories.0.name', 'Coffee');

        $this->postJson('/api/v1/public/orders', [
            'shop_id' => $this->shop->id,
            'customer_name' => 'Ali',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertUnprocessable()->assertJsonPath('product_id', $product->id);
    }
}
