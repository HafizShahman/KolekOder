<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Staff accounts: a user belongs to at most one shop, with a role
 * (owner, manager, cashier, kitchen). Every existing shop owner gets an
 * owner row so the shop lookup works the same for owners and staff.
 * Orders record who handled them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->string('status', 20)->default('active'); // active | invited | inactive
            $table->string('invite_token', 64)->nullable()->unique();
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();

            $table->index(['shop_id', 'status']);
        });

        $now = now();
        DB::table('shops')->whereNotNull('user_id')->orderBy('id')->each(function ($shop) use ($now) {
            DB::table('shop_staff')->insertOrIgnore([
                'shop_id' => $shop->id,
                'user_id' => $shop->user_id,
                'role' => 'owner',
                'status' => 'active',
                'joined_at' => $shop->created_at ?? $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('handled_by')->nullable()->after('customer_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('handled_by');
        });
        Schema::dropIfExists('shop_staff');
    }
};
