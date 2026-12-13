<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * orders.status was a database enum without "ready". Make it a plain string
 * validated by App\Domain\Orders\OrderStatus, so new statuses need no ALTER.
 * Every existing value stays valid, so there is nothing to backfill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('status', 20)->default('pending')->change();
        });
    }

    public function down(): void
    {
        // The old enum has no "ready": fall back to the step before it.
        DB::table('orders')->where('status', 'ready')->update(['status' => 'preparing']);

        Schema::table('orders', function (Blueprint $table) {
            $table->enum('status', ['pending', 'preparing', 'completed', 'cancelled'])->default('pending')->change();
        });
    }
};
