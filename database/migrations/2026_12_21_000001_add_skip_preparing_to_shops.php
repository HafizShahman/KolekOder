<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            // Short order flow for one-person shops: New → Ready → Collected.
            $table->boolean('skip_preparing')->default(false)->after('pickup_slot_capacity');
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn('skip_preparing');
        });
    }
};
