<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_link_email_opens_the_app_set_new_password_screen(): void
    {
        config(['app.frontend_url' => 'https://app.example.test']);
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson('/api/v1/forgot-password', ['email' => $user->email])->assertOk();

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $mail) use ($user) {
            $url = $mail->toMail($user)->actionUrl;
            $this->assertStringStartsWith('https://app.example.test/reset-password?token=', $url);
            $this->assertStringContainsString('email='.urlencode($user->email), $url);

            return true;
        });

        // The server form still works for links sent before this change.
        $this->get('/password/reset/some-token?email='.urlencode($user->email))->assertOk()->assertSee('Reset your password');
    }

    public function test_api_reset_needs_only_one_password_field(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/reset-password', [
            'token' => Password::createToken($user),
            'email' => $user->email,
            'password' => 'one-field-only',
        ])->assertOk();

        $this->assertTrue(Hash::check('one-field-only', $user->fresh()->password));
    }

    public function test_reset_form_sets_password_and_returns_to_the_app_login(): void
    {
        config(['app.frontend_url' => 'https://app.example.test']);
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->post('/password/reset', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertRedirect('https://app.example.test/login');

        $this->assertTrue(Hash::check('brand-new-pass', $user->fresh()->password));
        $this->assertGuest('web');
    }

    public function test_api_reset_answers_json(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/reset-password', [
            'token' => Password::createToken($user),
            'email' => $user->email,
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertOk()->assertJsonStructure(['message']);
    }

    public function test_legacy_web_pages_are_gone_but_health_check_stays(): void
    {
        $this->get('/up')->assertOk();
        $this->get('/login')->assertNotFound();
        $this->get('/shop')->assertNotFound();
        $this->getJson('/')->assertOk()->assertJsonStructure(['name', 'api']);
    }

    public function test_forgot_password_answers_the_same_for_unknown_emails(): void
    {
        Notification::fake();

        $this->postJson('/api/forgot-password', ['email' => 'nobody@example.test'])->assertOk()->assertJsonStructure(['message']);
        $this->postJson('/api/forgot-password', ['email' => 'not-an-email'])->assertStatus(422);
        Notification::assertNothingSent();
    }
}
