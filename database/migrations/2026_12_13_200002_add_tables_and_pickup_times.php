<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table mode and pickup times are per-shop settings, both off by default.
 * Tables carry their own QR token; orders know their table, whether they
 * are dine-in or takeaway, and when they are to be picked up.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->boolean('tables_enabled')->default(false)->after('operation_hours');
            $table->boolean('pickup_scheduling_enabled')->default(false)->after('tables_enabled');
            $table->unsignedSmallInteger('pickup_slot_minutes')->default(15)->after('pickup_scheduling_enabled');
            $table->unsignedSmallInteger('pickup_lead_minutes')->default(15)->after('pickup_slot_minutes');
            $table->unsignedSmallInteger('pickup_slot_capacity')->nullable()->after('pickup_lead_minutes');
        });

        Schema::create('shop_tables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('label', 40);
            $table->string('qr_token', 32)->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['shop_id', 'label']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('table_id')->nullable()->after('handled_by')->constrained('shop_tables')->nullOnDelete();
            $table->string('fulfilment', 20)->default('takeaway')->after('table_id');
            $table->timestamp('pickup_at')->nullable()->after('fulfilment');

            $table->index(['shop_id', 'pickup_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['shop_id', 'pickup_at']);
            $table->dropConstrainedForeignId('table_id');
            $table->dropColumn(['fulfilment', 'pickup_at']);
        });
        Schema::dropIfExists('shop_tables');
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn(['tables_enabled', 'pickup_scheduling_enabled', 'pickup_slot_minutes', 'pickup_lead_minutes', 'pickup_slot_capacity']);
        });
    }
};
