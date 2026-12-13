<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SaaS billing: each paid period is a shop_subscriptions row (now with its
 * plan and grace end); invoices are issued before a period ends.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_subscriptions', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->after('shop_id')->constrained()->nullOnDelete();
            $table->date('grace_until')->nullable()->after('valid_until');
        });

        Schema::table('shops', function (Blueprint $table) {
            $table->date('trial_ends_at')->nullable()->after('plan_id');
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('shop_subscriptions')->nullOnDelete();
            $table->string('number', 30)->unique();
            $table->decimal('amount', 10, 2);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 20)->default('open'); // open | paid | void
            $table->timestamp('issued_at');
            $table->date('due_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->index(['shop_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn('trial_ends_at');
        });
        Schema::table('shop_subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plan_id');
            $table->dropColumn('grace_until');
        });
    }
};
