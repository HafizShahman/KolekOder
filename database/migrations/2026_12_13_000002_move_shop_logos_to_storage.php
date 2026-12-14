<?php

use App\Domain\Catalog\ShopLogo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Move shop logos out of the shops.shop_logo LONGTEXT (base64 data URIs)
 * into files on the public disk, referenced by shops.logo_path.
 * The old column is dropped by the next migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->string('logo_path')->nullable()->after('shop_logo');
        });

        $logos = app(ShopLogo::class);

        DB::table('shops')->whereNotNull('shop_logo')->where('shop_logo', '!=', '')
            ->select('id', 'shop_logo')->orderBy('id')
            ->chunkById(50, function ($shops) use ($logos) {
                foreach ($shops as $shop) {
                    $path = str_starts_with($shop->shop_logo, 'data:')
                        ? $logos->storeDataUri($shop->id, $shop->shop_logo)
                        // Logos from before the blob era were already a path on the public disk.
                        : (Storage::disk(ShopLogo::DISK)->exists($shop->shop_logo) ? $shop->shop_logo : null);

                    if ($path) {
                        DB::table('shops')->where('id', $shop->id)->update(['logo_path' => $path]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Put files back as data URIs so the old code can read them.
        DB::table('shops')->whereNotNull('logo_path')->select('id', 'logo_path')->orderBy('id')
            ->chunkById(50, function ($shops) {
                foreach ($shops as $shop) {
                    $disk = Storage::disk(ShopLogo::DISK);
                    if ($disk->exists($shop->logo_path)) {
                        $uri = 'data:'.$disk->mimeType($shop->logo_path).';base64,'.base64_encode($disk->get($shop->logo_path));
                        DB::table('shops')->where('id', $shop->id)->update(['shop_logo' => $uri]);
                    }
                }
            });

        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn('logo_path');
        });
    }
};
