<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How an order was paid. Counter orders record cash, card or DuitNow QR
 * when charged; QR orders stay unpaid (pay at counter) until online
 * payments arrive in Phase 4.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('payment_status', 20)->default('unpaid')->after('pickup_at'); // unpaid | paid | refunded
            $table->string('payment_method', 20)->nullable()->after('payment_status'); // cash | card | duitnow_qr | online
            $table->timestamp('paid_at')->nullable()->after('payment_method');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['payment_status', 'payment_method', 'paid_at']);
        });
    }
};
