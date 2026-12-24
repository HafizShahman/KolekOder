<?php

namespace Tests\Feature\Domain;

use App\Models\Product;
use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductImageTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_migration_moves_base64_photos_to_files_and_drops_the_blob(): void
    {
        $drop = require database_path('migrations/2026_12_17_000002_drop_image_blob_from_products.php');
        $move = require database_path('migrations/2026_12_17_000001_move_product_images_to_storage.php');

        // Back to the old schema, with a blob photo, an old path photo and no photo.
        $drop->down();
        $move->down();
        Storage::disk('public')->put('products/old.png', 'old');
        $blob = Product::factory()->create();
        $legacyPath = Product::factory()->create();
        $none = Product::factory()->create();
        DB::table('products')->where('id', $blob->id)->update(['image' => 'data:image/png;base64,'.self::PNG]);
        DB::table('products')->where('id', $legacyPath->id)->update(['image' => 'products/old.png']);

        $move->up();
        $drop->up();

        $this->assertFalse(Schema::hasColumn('products', 'image'));

        $path = $blob->fresh()->image_path;
        $this->assertMatchesRegularExpression("#^product-images/{$blob->id}-[a-z0-9]{12}\\.png$#", $path);
        $this->assertSame(base64_decode(self::PNG), Storage::disk('public')->get($path));
        $this->assertSame(Storage::disk('public')->url($path), $blob->fresh()->image);

        $this->assertSame('products/old.png', $legacyPath->fresh()->image_path);
        $this->assertNull($none->fresh()->image);
    }

    public function test_rolling_back_puts_the_photo_back_as_a_data_uri(): void
    {
        $drop = require database_path('migrations/2026_12_17_000002_drop_image_blob_from_products.php');
        $move = require database_path('migrations/2026_12_17_000001_move_product_images_to_storage.php');
        $product = Product::factory()->create();
        Storage::disk('public')->put('product-images/p.png', base64_decode(self::PNG));
        DB::table('products')->where('id', $product->id)->update(['image_path' => 'product-images/p.png']);

        $drop->down();
        $move->down();

        $this->assertStringStartsWith('data:image/png;base64,', DB::table('products')->where('id', $product->id)->value('image'));
        $move->up();
        $drop->up();
    }

    public function test_blob_column_is_kept_when_a_moved_file_is_missing(): void
    {
        $drop = require database_path('migrations/2026_12_17_000002_drop_image_blob_from_products.php');
        $drop->down();
        $product = Product::factory()->create();
        $product->forceFill(['image_path' => 'product-images/gone.png'])->save();

        try {
            $drop->up();
            $this->fail('The blob column was dropped although a file was missing.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('product-images/gone.png', $e->getMessage());
        }
        $this->assertTrue(Schema::hasColumn('products', 'image'));

        Storage::disk('public')->put('product-images/gone.png', 'x');
        $drop->up();
        $this->assertFalse(Schema::hasColumn('products', 'image'));
    }

    public function test_upload_replace_and_delete_keep_one_file_per_product(): void
    {
        $shop = Shop::factory()->create();
        Sanctum::actingAs($shop->user);

        $created = $this->post('/api/v1/shop/settings/products', ['name' => 'Kopi', 'price' => 3, 'image' => UploadedFile::fake()->image('a.png')], ['Accept' => 'application/json'])
            ->assertCreated()->json('product');
        $product = Product::find($created['id']);
        $first = $product->image_path;
        Storage::disk('public')->assertExists($first);
        $this->assertSame(Storage::disk('public')->url($first), $created['image']);
        $this->assertArrayNotHasKey('image_path', $created);

        $updated = $this->post("/api/v1/shop/settings/products/{$product->id}", ['_method' => 'PUT', 'name' => 'Kopi', 'price' => 3, 'image' => UploadedFile::fake()->image('b.png')], ['Accept' => 'application/json'])
            ->assertOk()->json('product');
        $second = $product->fresh()->image_path;
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);
        $this->assertSame(Storage::disk('public')->url($second), $updated['image']);

        // Saving without a new photo keeps the current one.
        $this->putJson("/api/v1/shop/settings/products/{$product->id}", ['name' => 'Kopi O', 'price' => 3])->assertOk();
        Storage::disk('public')->assertExists($second);

        $this->deleteJson("/api/v1/shop/settings/products/{$product->id}")->assertOk();
        Storage::disk('public')->assertMissing($second);
    }

    public function test_photos_can_be_up_to_1_mb(): void
    {
        $shop = Shop::factory()->create();
        Sanctum::actingAs($shop->user);
        $product = Product::factory()->for($shop)->create();
        $body = fn (int $kb) => ['name' => 'Kopi', 'price' => 3, 'image' => UploadedFile::fake()->image('a.png')->size($kb)];
        $json = ['Accept' => 'application/json'];

        $this->post('/api/v1/shop/settings/products', $body(1024), $json)->assertCreated();
        $this->post('/api/v1/shop/settings/products', $body(1025), $json)->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->post("/api/v1/shop/settings/products/{$product->id}", ['_method' => 'PUT'] + $body(1024), $json)->assertOk();
        $this->post("/api/v1/shop/settings/products/{$product->id}", ['_method' => 'PUT'] + $body(1025), $json)->assertUnprocessable()->assertJsonValidationErrors('image');
    }

    public function test_public_menu_sends_the_photo_url(): void
    {
        $shop = Shop::factory()->create(['initial' => 'KOPI']);
        $product = Product::factory()->for($shop)->create();
        $product->forceFill(['image_path' => 'product-images/x.png'])->save();

        $json = $this->getJson('/api/v1/public/shop/KOPI/products')->assertOk()->json();
        $this->assertStringContainsString(Storage::disk('public')->url('product-images/x.png'), json_encode($json, JSON_UNESCAPED_SLASHES));
        $this->assertStringNotContainsString('image_path', json_encode($json));
    }
}
