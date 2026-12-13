<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menu categories, plus sold-out and stock tracking.
 *
 * stock_qty null = stock is not tracked for that product (the default).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['shop_id', 'sort_order']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('shop_id')->constrained()->nullOnDelete();
            $table->boolean('is_sold_out')->default(false)->after('is_available');
            $table->unsignedInteger('stock_qty')->nullable()->after('is_sold_out');
            $table->unsignedInteger('low_stock_threshold')->nullable()->after('stock_qty');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->boolean('is_sold_out')->default(false)->after('is_default');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn('is_sold_out');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
            $table->dropColumn(['is_sold_out', 'stock_qty', 'low_stock_threshold']);
        });

        Schema::dropIfExists('categories');
    }
};
