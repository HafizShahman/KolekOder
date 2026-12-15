<?php

namespace Tests\Feature\Domain;

use App\Domain\Accounts\AccountService;
use App\Domain\Catalog\ProductService;
use App\Domain\Catalog\ShopSettingsService;
use App\Models\Product;
use App\Models\ProductAddon;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogServicesTest extends TestCase
{
    use RefreshDatabase;

    private ProductService $products;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->products = app(ProductService::class);
        $this->shop = Shop::factory()->create();
    }

    public function test_create_product_with_variants_and_addons(): void
    {
        $product = $this->products->create($this->shop, [
            'name' => 'Mocha',
            'price' => 12,
            'variants' => [['name' => 'Hot', 'is_default' => true], ['name' => 'Cold', 'price_modifier' => 1]],
            'addons' => [['name' => 'Cream']],
        ]);

        $this->assertSame($this->shop->id, $product->shop_id);
        $this->assertSame(['Hot', 'Cold'], $product->variants->pluck('name')->all());
        $this->assertTrue($product->variants->first()->is_default);
        $this->assertSame('0.00', $product->variants->first()->price_modifier);
        $this->assertSame('0.00', $product->addons->first()->price);
        $this->assertNull($product->image);
    }

    public function test_create_product_stores_image_as_a_file(): void
    {
        Storage::fake('public');
        $product = $this->products->create($this->shop, ['name' => 'Tea', 'price' => 5], UploadedFile::fake()->image('tea.png'));

        Storage::disk('public')->assertExists($product->image_path);
        $this->assertSame(Storage::disk('public')->url($product->image_path), $product->image);
    }

    public function test_update_syncs_variants_and_addons(): void
    {
        $product = Product::factory()->create(['shop_id' => $this->shop->id]);
        $keep = ProductVariant::factory()->create(['product_id' => $product->id, 'name' => 'Hot']);
        $drop = ProductVariant::factory()->create(['product_id' => $product->id, 'name' => 'Cold']);
        ProductAddon::factory()->create(['product_id' => $product->id]);

        $updated = $this->products->update($product, [
            'name' => 'Renamed',
            'price' => 9,
            'variants' => [['id' => $keep->id, 'name' => 'Hot+', 'price_modifier' => 2], ['name' => 'Large']],
        ]);

        $this->assertSame('Renamed', $updated->name);
        $this->assertSame(['Hot+', 'Large'], $updated->variants->pluck('name')->all());
        $this->assertModelMissing($drop);
        $this->assertCount(0, $updated->addons, 'add-ons left out of the request are removed');
    }

    public function test_toggle_and_delete(): void
    {
        $product = Product::factory()->create(['shop_id' => $this->shop->id, 'is_available' => true]);

        $this->assertFalse($this->products->toggleAvailability($product)->is_available);
        $this->assertTrue($this->products->toggleAvailability($product)->is_available);

        $this->products->delete($product);
        $this->assertModelMissing($product);
    }

    public function test_reorder_only_touches_own_products(): void
    {
        [$a, $b] = Product::factory()->count(2)->create(['shop_id' => $this->shop->id]);
        $foreign = Product::factory()->create(['sort_order' => 7]);

        $this->products->reorder($this->shop, [$b->id, $a->id, $foreign->id]);

        $this->assertSame(0, $b->fresh()->sort_order);
        $this->assertSame(1, $a->fresh()->sort_order);
        $this->assertSame(7, $foreign->fresh()->sort_order);
        $this->assertSame([$b->id, $a->id], $this->products->forShop($this->shop)->pluck('id')->all());
    }

    public function test_settings_update_details_decodes_hours_and_stores_logo(): void
    {
        Storage::fake('public');
        $settings = app(ShopSettingsService::class);
        $hours = [['day' => 1, 'is_closed' => false, 'start_time' => '08:00', 'end_time' => '18:00']];

        $shop = $settings->updateDetails(
            $this->shop,
            ['shop_name' => 'Kopi Co', 'operation_hours' => json_encode($hours), 'not_allowed' => 'x'],
            UploadedFile::fake()->image('logo.jpg'),
        );

        $this->assertSame('Kopi Co', $shop->fresh()->shop_name);
        $this->assertSame($hours, $shop->fresh()->operation_hours);
        Storage::disk('public')->assertExists($shop->fresh()->logo_path);
        $this->assertStringEndsWith($shop->fresh()->logo_path, $shop->fresh()->shop_logo);
    }

    public function test_settings_update_colors_defaults_theme(): void
    {
        $shop = app(ShopSettingsService::class)->updateColors($this->shop, '#ff0000', null, null);

        $this->assertSame(['primary' => '#ff0000', 'secondary' => null, 'theme' => 'light'], $shop->fresh()->color_setting);
    }

    public function test_account_profile_and_password(): void
    {
        $accounts = app(AccountService::class);
        $user = User::factory()->create();

        $this->assertSame('new@example.com', $accounts->updateProfile($user, 'New', 'new@example.com')->email);

        $this->assertFalse($accounts->changePassword($user, 'wrong', 'newpassword'));
        $this->assertTrue(Hash::check('password', $user->fresh()->password));

        $this->assertTrue($accounts->changePassword($user, 'password', 'newpassword'));
        $this->assertTrue(Hash::check('newpassword', $user->fresh()->password));
    }
}
