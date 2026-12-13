<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            $table->decimal('price', 10, 2)->default(0);
            $table->unsignedSmallInteger('trial_days')->default(14);
            $table->json('limits');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('shops', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->after('is_active')->constrained('plans')->nullOnDelete();
        });

        // Starting tiers agreed with the product owner (prices still to confirm).
        $now = now();
        $tiers = [
            ['Solo', 'solo', 'For one-person shops and street vendors', 19, 14, [
                'staff_seats' => 0, 'outlets' => 1, 'kds' => false, 'tables' => false, 'customer_tiers' => false,
                'insights' => 'basic', 'delivery' => false, 'audit_log' => false,
            ]],
            ['Starter', 'starter', 'A small team behind one counter', 49, 14, [
                'staff_seats' => 2, 'outlets' => 1, 'kds' => true, 'tables' => true, 'customer_tiers' => false,
                'insights' => 'basic', 'delivery' => false, 'audit_log' => false,
            ]],
            ['Pro', 'pro', 'Busy shops that want tiers and full insights', 89, 14, [
                'staff_seats' => 5, 'outlets' => 1, 'kds' => true, 'tables' => true, 'customer_tiers' => true,
                'insights' => 'full', 'delivery' => true, 'audit_log' => false,
            ]],
            ['Business', 'business', 'Several outlets and a bigger team', 199, 30, [
                'staff_seats' => null, 'outlets' => 3, 'kds' => true, 'tables' => true, 'customer_tiers' => true,
                'insights' => 'full', 'delivery' => true, 'audit_log' => true,
            ]],
        ];

        foreach ($tiers as $i => [$name, $slug, $description, $price, $trial, $limits]) {
            DB::table('plans')->insert([
                'name' => $name, 'slug' => $slug, 'description' => $description, 'price' => $price,
                'trial_days' => $trial, 'limits' => json_encode($limits), 'is_active' => true,
                'sort_order' => $i, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plan_id');
        });
        Schema::dropIfExists('plans');
    }
};
