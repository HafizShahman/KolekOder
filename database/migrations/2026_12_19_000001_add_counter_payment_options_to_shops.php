<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            // Counter payment methods beyond cash, each off until the shop turns it on.
            $table->boolean('counter_card')->default(false)->after('pay_at_counter');
            $table->boolean('counter_qr')->default(false)->after('counter_card');
            $table->string('duitnow_qr_path')->nullable()->after('counter_qr');
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn(['counter_card', 'counter_qr', 'duitnow_qr_path']);
        });
    }
};
