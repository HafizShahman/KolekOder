<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->date('birthday')->nullable()->after('email');
        });

        Schema::create('loyalty_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->unsignedInteger('min_stamps')->default(0); // stamps earned in the last 12 months
            $table->decimal('multiplier', 3, 2)->default(1);
            $table->string('perks')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('promos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('type', 20); // multiplier | bonus | birthday | first_order | voucher
            $table->string('description')->nullable();
            $table->decimal('multiplier', 3, 2)->nullable();
            $table->unsignedSmallInteger('bonus_stamps')->nullable();
            $table->json('weekdays')->nullable(); // ISO 1-7, null = every day
            $table->string('code', 40)->nullable();
            $table->string('discount_type', 10)->nullable(); // fixed | percent
            $table->decimal('discount_value', 8, 2)->nullable();
            $table->decimal('min_spend', 8, 2)->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('uses')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['shop_id', 'code']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('stamps_awarded')->nullable()->after('total_cups');
            $table->json('promos_applied')->nullable()->after('stamps_awarded');
            $table->foreignId('voucher_id')->nullable()->after('promos_applied')->constrained('promos')->nullOnDelete();
            $table->decimal('discount_amount', 10, 2)->default(0)->after('voucher_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voucher_id');
            $table->dropColumn(['stamps_awarded', 'promos_applied', 'discount_amount']);
        });
        Schema::dropIfExists('promos');
        Schema::dropIfExists('loyalty_tiers');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('birthday');
        });
    }
};
