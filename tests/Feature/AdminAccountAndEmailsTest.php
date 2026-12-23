<?php

namespace Tests\Feature;

use App\Domain\Notifications\ClientEmailService;
use App\Domain\Platform\PlatformSettings;
use App\Models\ClientEmail;
use App\Models\Order;
use App\Models\Shop;
use App\Models\User;
use App\Notifications\ShopReminder;
use App\Notifications\TestEmail;
use App\Notifications\WelcomeToKolekOder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminAccountAndEmailsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'system_owner']);
        Sanctum::actingAs($admin);

        return $admin;
    }

    public function test_admin_edits_profile_and_password(): void
    {
        $admin = $this->admin();

        $this->putJson('/api/admin/profile', ['name' => 'Boss', 'email' => 'boss@example.com', 'phone' => '012 345'])
            ->assertOk()->assertJsonPath('user.name', 'Boss');
        $this->assertSame('012 345', $admin->fresh()->phone);

        $this->putJson('/api/admin/profile/password', ['current_password' => 'wrong', 'password' => 'newpassword1', 'password_confirmation' => 'newpassword1'])->assertStatus(422);
        $this->putJson('/api/admin/profile/password', ['current_password' => 'password', 'password' => 'newpassword1', 'password_confirmation' => 'newpassword1'])->assertOk();
    }

    public function test_profile_and_settings_are_for_the_system_owner_only(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'shop']));

        $this->getJson('/api/admin/profile')->assertForbidden();
        $this->getJson('/api/admin/settings')->assertForbidden();
    }

    public function test_settings_default_save_and_validate(): void
    {
        $this->admin();

        $this->getJson('/api/admin/settings')->assertOk()->assertJsonPath('settings.reminders', true)->assertJsonPath('settings.trial_ending_days', 3);
        $this->putJson('/api/admin/settings', ['reminders' => false, 'quiet_after_days' => 30, 'support_email' => 'help@example.com'])
            ->assertOk()->assertJsonPath('settings.reminders', false);
        $this->assertSame(30, app(PlatformSettings::class)->get('quiet_after_days'));
        $this->putJson('/api/admin/settings', ['quiet_after_days' => 1])->assertStatus(422);
    }

    public function test_test_email_goes_to_the_admin(): void
    {
        Notification::fake();
        $admin = $this->admin();

        $this->postJson('/api/admin/settings/test-email')->assertOk();
        Notification::assertSentTo($admin, TestEmail::class);
    }

    public function test_admin_sends_a_welcome_by_hand_and_it_is_logged(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $shop = Shop::factory()->create();

        $this->postJson("/api/admin/shops/{$shop->id}/email", ['type' => 'welcome'])->assertOk()->assertJsonPath('emails.0.trigger', 'manual');
        Notification::assertSentTo($shop->user, WelcomeToKolekOder::class);
        $this->assertDatabaseHas('client_emails', ['shop_id' => $shop->id, 'type' => 'welcome', 'sent_by' => $admin->id]);
        $this->postJson("/api/admin/shops/{$shop->id}/email", ['type' => 'nonsense'])->assertStatus(422);
        $this->getJson("/api/admin/shops/{$shop->id}/emails")->assertOk()->assertJsonCount(1, 'emails');
    }

    public function test_new_shop_signup_gets_a_welcome_unless_switched_off(): void
    {
        Notification::fake();
        $this->postJson('/api/register', ['account_type' => 'shop', 'name' => 'Ann', 'email' => 'ann@example.com', 'password' => 'password123', 'shop_name' => 'Ann Cafe', 'initial' => 'ANN'])->assertSuccessful();
        Notification::assertSentTo(User::where('email', 'ann@example.com')->first(), WelcomeToKolekOder::class);

        app(PlatformSettings::class)->update(['welcome_email' => false]);
        Notification::fake();
        $this->postJson('/api/register', ['account_type' => 'shop', 'name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'password123', 'shop_name' => 'Bob Cafe', 'initial' => 'BOB'])->assertSuccessful();
        Notification::assertNothingSent();
    }

    public function test_cron_sends_each_reminder_to_the_right_shops_and_not_twice(): void
    {
        Notification::fake();
        $notSetUp = Shop::factory()->create(['onboarded_at' => null, 'created_at' => now()->subDays(5)]);
        $newToday = Shop::factory()->create(['onboarded_at' => null]);
        $trialEnding = Shop::factory()->create(['onboarded_at' => now(), 'trial_ends_at' => today()->addDays(2)]);
        $quiet = Shop::factory()->create(['onboarded_at' => now()->subDays(40), 'created_at' => now()->subDays(40)]);
        $busy = Shop::factory()->create(['onboarded_at' => now()->subDays(40), 'created_at' => now()->subDays(40)]);
        Order::factory()->for($busy)->create(['created_at' => now()->subDay()]);

        $sent = app(ClientEmailService::class)->runReminders();

        $this->assertSame(['setup' => 1, 'ending' => 1, 'quiet' => 1], $sent);
        Notification::assertSentTo($notSetUp->user, ShopReminder::class, fn ($n) => $n->kind === 'setup');
        Notification::assertSentTo($trialEnding->user, ShopReminder::class, fn ($n) => $n->kind === 'ending');
        Notification::assertSentTo($quiet->user, ShopReminder::class, fn ($n) => $n->kind === 'quiet');
        Notification::assertNotSentTo($newToday->user, ShopReminder::class);
        Notification::assertNotSentTo($busy->user, ShopReminder::class);

        $this->assertSame(['setup' => 0, 'ending' => 0, 'quiet' => 0], app(ClientEmailService::class)->runReminders());
        $this->assertSame(3, ClientEmail::where('trigger', 'cron')->count());
    }

    public function test_cron_does_nothing_when_reminders_are_switched_off(): void
    {
        Notification::fake();
        app(PlatformSettings::class)->update(['reminders' => false]);
        Shop::factory()->create(['onboarded_at' => null, 'created_at' => now()->subDays(5)]);

        $this->artisan('clients:remind')->assertSuccessful();
        Notification::assertNothingSent();
    }

    public function test_forgot_password_still_answers_normally_when_the_mail_server_fails(): void
    {
        $user = User::factory()->create();
        ResetPassword::toMailUsing(fn () => throw new \RuntimeException('SMTP down'));
        config(['mail.default' => 'array']);

        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk()->assertJsonStructure(['message']);
        $this->postJson('/api/forgot-password', ['email' => 'nobody@example.com'])->assertOk()->assertJsonStructure(['message']);

        ResetPassword::toMailUsing(null);
    }
}
