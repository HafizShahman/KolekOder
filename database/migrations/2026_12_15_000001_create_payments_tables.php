<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 online payments: each shop connects its own Billplz account (the
 * money goes to the shop), and every online payment attempt is recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_payment_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('gateway', 20)->default('billplz');
            $table->text('api_key');              // encrypted
            $table->text('x_signature_key');      // encrypted
            $table->string('collection_id', 40);
            $table->boolean('sandbox')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('invoice_id')->nullable()->index(); // SaaS invoices (KolekOder #11)
            $table->string('gateway', 20);
            $table->string('ref', 64)->nullable();   // the gateway's bill id
            $table->decimal('amount', 10, 2);
            $table->string('status', 20)->default('pending'); // pending | paid | failed | cancelled | refunded
            $table->string('method', 20)->nullable();         // fpx | duitnow_qr | online
            $table->string('url')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->unique(['gateway', 'ref']);
        });

        Schema::table('shops', function (Blueprint $table) {
            $table->boolean('pay_at_counter')->default(true)->after('pickup_scheduling_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn('pay_at_counter');
        });
        Schema::dropIfExists('payments');
        Schema::dropIfExists('shop_payment_accounts');
    }
};
