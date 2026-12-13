<?php

namespace Tests\Feature\Domain;

use App\Domain\Catalog\ShopLogo;
use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShopLogoTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_migration_moves_base64_logos_to_files_and_drops_the_blob(): void
    {
        $drop = require database_path('migrations/2026_12_13_000003_drop_shop_logo_blob_from_shops.php');
        $move = require database_path('migrations/2026_12_13_000002_move_shop_logos_to_storage.php');

        // Back to the pre-#4 schema, with a blob logo, an old path logo and no logo.
        $drop->down();
        $move->down();
        Storage::disk('public')->put('logos/old.png', 'old');
        $blob = Shop::factory()->create();
        $legacyPath = Shop::factory()->create();
        $none = Shop::factory()->create();
        DB::table('shops')->where('id', $blob->id)->update(['shop_logo' => 'data:image/png;base64,'.self::PNG]);
        DB::table('shops')->where('id', $legacyPath->id)->update(['shop_logo' => 'logos/old.png']);

        $move->up();
        $drop->up();

        $this->assertFalse(Schema::hasColumn('shops', 'shop_logo'));

        $path = $blob->fresh()->logo_path;
        $this->assertMatchesRegularExpression("#^shop-logos/{$blob->id}-[a-z0-9]{12}\\.png$#", $path);
        $this->assertSame(base64_decode(self::PNG), Storage::disk('public')->get($path));
        $this->assertSame(Storage::disk('public')->url($path), $blob->fresh()->shop_logo);

        $this->assertSame('logos/old.png', $legacyPath->fresh()->logo_path);
        $this->assertNull($none->fresh()->logo_path);
        $this->assertNull($none->fresh()->shop_logo);
    }

    public function test_store_data_uri_rejects_non_images(): void
    {
        $logos = app(ShopLogo::class);

        $this->assertNull($logos->storeDataUri(1, 'data:text/plain;base64,aGVsbG8='));
        $this->assertNull($logos->storeDataUri(1, 'data:image/png;base64,***'));
        $this->assertStringEndsWith('.jpg', $logos->storeDataUri(1, 'data:image/jpeg;base64,'.self::PNG));
    }

    public function test_uploading_a_new_logo_replaces_the_old_file(): void
    {
        $shop = Shop::factory()->create();
        $logos = app(ShopLogo::class);

        $first = $logos->replace($shop, UploadedFile::fake()->image('a.png'));
        $second = $logos->replace($shop, UploadedFile::fake()->image('b.png'));

        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);
    }

    public function test_api_returns_logo_url_and_never_the_path(): void
    {
        $shop = Shop::factory()->create(['initial' => 'KOPI']);
        $this->actingAs($shop->user, 'sanctum')
            ->post('/api/v1/shop/settings', ['shop_name' => 'Kopi', 'shop_logo' => UploadedFile::fake()->image('logo.png')], ['Accept' => 'application/json'])
            ->assertOk();

        $url = $this->getJson('/api/public/shop/KOPI')->assertOk()->json('shop.shop_logo');
        $this->assertStringStartsWith(Storage::disk('public')->url('shop-logos/'), $url);

        $this->getJson('/api/shop/settings')->assertJsonMissingPath('shop.logo_path')->assertJsonPath('shop.shop_logo', $url);
    }
}
