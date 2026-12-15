<?php

use App\Domain\Catalog\ProductImage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Move product photos out of the products.image LONGTEXT (base64 data URIs)
 * into files on the public disk, referenced by products.image_path.
 * The old column is dropped by the next migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('image_path')->nullable()->after('image');
        });

        $images = app(ProductImage::class);

        DB::table('products')->whereNotNull('image')->where('image', '!=', '')
            ->select('id', 'image')->orderBy('id')
            ->chunkById(50, function ($products) use ($images) {
                foreach ($products as $product) {
                    $path = str_starts_with($product->image, 'data:')
                        ? $images->storeDataUri($product->id, $product->image)
                        // Photos from before the blob era were already a path on the public disk.
                        : (Storage::disk(ProductImage::DISK)->exists($product->image) ? $product->image : null);

                    if ($path) {
                        DB::table('products')->where('id', $product->id)->update(['image_path' => $path]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Put files back as data URIs so the old code can read them.
        $images = app(ProductImage::class);

        DB::table('products')->whereNotNull('image_path')->select('id', 'image_path')->orderBy('id')
            ->chunkById(50, function ($products) use ($images) {
                foreach ($products as $product) {
                    if ($uri = $images->toDataUri($product->image_path)) {
                        DB::table('products')->where('id', $product->id)->update(['image' => $uri]);
                    }
                }
            });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('image_path');
        });
    }
};
