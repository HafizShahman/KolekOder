<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 web push: one row per browser a user allowed notifications in,
 * plus the user's notification choices, phone and birthday on the account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('endpoint');
            $table->string('endpoint_hash', 64)->unique(); // sha256 of the endpoint (endpoints are long)
            $table->string('public_key', 120); // p256dh, base64url
            $table->string('auth_token', 40);  // auth secret, base64url
            $table->string('user_agent')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->after('email');
            $table->json('notification_prefs')->nullable()->after('birthday');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'notification_prefs']);
        });
        Schema::dropIfExists('push_subscriptions');
    }
};
