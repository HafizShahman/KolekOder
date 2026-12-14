<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            // food_beverage, bakery_cafe, retail, services, other (Admin › Shops by type).
            $table->string('business_type', 30)->nullable()->after('shop_name');
            // Extra grace a platform admin gave; cleared when an invoice is paid.
            $table->date('grace_extended_until')->nullable()->after('trial_ends_at');
            // Onboarding: set when the owner finishes (or skips) the new shop set-up.
            $table->timestamp('onboarded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn(['business_type', 'grace_extended_until', 'onboarded_at']);
        });
    }
};
