<?php

use App\Domain\Catalog\ProductImage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Product photos now live on the storage disk (see the previous migration). */
return new class extends Migration
{
    public function up(): void
    {
        // Never drop the only copy: every moved image must be on the disk.
        $missing = DB::table('products')->whereNotNull('image_path')->pluck('image_path')
            ->reject(fn ($path) => Storage::disk(ProductImage::DISK)->exists($path));
        if ($missing->isNotEmpty()) {
            throw new RuntimeException('Image files missing on the public disk, so the old column was kept: '.$missing->take(5)->implode(', '));
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('image');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->longText('image')->nullable()->after('price');
        });
    }
};
