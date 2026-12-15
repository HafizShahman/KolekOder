<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Platform-wide switches the system owner can change without a deploy.
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        // Every welcome / reminder email sent to a shop owner, by hand or by the cron.
        Schema::create('client_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);     // welcome | setup | ending | quiet
            $table->string('trigger', 10);  // signup | manual | cron
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['shop_id', 'type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_emails');
        Schema::dropIfExists('platform_settings');
    }
};
