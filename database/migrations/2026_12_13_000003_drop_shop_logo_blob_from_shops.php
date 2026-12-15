<?php

use App\Domain\Catalog\ShopLogo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Logos now live on the storage disk (see the previous migration). */
return new class extends Migration
{
    public function up(): void
    {
        // Never drop the only copy: every moved image must be on the disk.
        $missing = DB::table('shops')->whereNotNull('logo_path')->pluck('logo_path')
            ->reject(fn ($path) => Storage::disk(ShopLogo::DISK)->exists($path));
        if ($missing->isNotEmpty()) {
            throw new RuntimeException('Image files missing on the public disk, so the old column was kept: '.$missing->take(5)->implode(', '));
        }

        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn('shop_logo');
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->longText('shop_logo')->nullable()->after('initial');
        });
    }
};
