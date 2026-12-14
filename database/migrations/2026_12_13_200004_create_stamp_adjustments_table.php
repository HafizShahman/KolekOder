<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stamps a shop adds or removes by hand (goodwill, corrections), with who
 * did it and why. Part of the customer's stamp history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stamp_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('amount'); // + added, - removed
            $table->string('reason', 255);
            $table->timestamps();

            $table->index(['customer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stamp_adjustments');
    }
};
