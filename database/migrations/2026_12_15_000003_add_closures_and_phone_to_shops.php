<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Closures & holidays (a date closed all day, or special hours) and the shop's phone. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->json('closures')->nullable()->after('operation_hours');
            $table->string('phone', 20)->nullable()->after('shop_address');
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn(['closures', 'phone']);
        });
    }
};
