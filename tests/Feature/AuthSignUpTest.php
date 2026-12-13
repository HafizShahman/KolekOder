<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthSignUpTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_signs_up_with_one_password_field_and_an_optional_phone(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Aina', 'email' => 'aina@example.test', 'password' => 'secret-pass-1', 'phone' => '+60 12-345 6789',
        ])->assertCreated()->assertJsonPath('user.role', 'customer')->assertJsonPath('user.phone', '+60 12-345 6789');

        $this->postJson('/api/register', ['name' => 'Ben', 'email' => 'ben@example.test', 'password' => 'secret-pass-1'])
            ->assertCreated()->assertJsonPath('user.phone', null);

        // An older client that still sends a confirmation must match.
        $this->postJson('/api/register', ['name' => 'C', 'email' => 'c@example.test', 'password' => 'secret-pass-1', 'password_confirmation' => 'other'])
            ->assertStatus(422)->assertJsonValidationErrors('password_confirmation');
        $this->postJson('/api/register', ['name' => 'D', 'email' => 'd@example.test', 'password' => 'secret-pass-1', 'phone' => 'call me'])
            ->assertStatus(422)->assertJsonValidationErrors('phone');
    }

    public function test_shop_signs_up_with_type_phone_and_plan_and_starts_the_trial(): void
    {
        $this->postJson('/api/register', [
            'account_type' => 'shop', 'name' => 'Hafiz', 'email' => 'owner@example.test', 'password' => 'secret-pass-1',
            'phone' => '012-345 6789', 'shop_name' => 'Roti Rumah', 'initial' => 'ROTI', 'business_type' => 'bakery_cafe', 'plan' => 'pro',
        ])->assertCreated()->assertJsonPath('user.role', 'shop');

        $shop = Shop::where('initial', 'ROTI')->with('plan')->firstOrFail();
        $this->assertSame('bakery_cafe', $shop->business_type);
        $this->assertSame('012-345 6789', $shop->phone);
        $this->assertSame('pro', $shop->plan->slug);
        $this->assertTrue($shop->trial_ends_at->isFuture());
        $this->assertNull($shop->onboarded_at);
        $this->assertSame('012-345 6789', User::where('email', 'owner@example.test')->value('phone'));

        $this->postJson('/api/register', [
            'account_type' => 'shop', 'name' => 'X', 'email' => 'x@example.test', 'password' => 'secret-pass-1',
            'shop_name' => 'X', 'initial' => 'XYZ', 'business_type' => 'spaceship', 'plan' => 'nope',
        ])->assertStatus(422)->assertJsonValidationErrors(['business_type', 'plan']);
    }

    public function test_menu_code_availability(): void
    {
        Shop::factory()->create(['initial' => 'ROTI']);

        $this->getJson('/api/public/shop-code?code=roti')->assertOk()->assertJson(['available' => false, 'reason' => 'taken']);
        $this->getJson('/api/public/shop-code?code=KOPI')->assertOk()->assertJson(['available' => true, 'reason' => null]);
        $this->getJson('/api/public/shop-code?code=no spaces')->assertOk()->assertJson(['available' => false, 'reason' => 'invalid']);
        $this->getJson('/api/public/shop-code?code=WAYTOOLONGCODE')->assertOk()->assertJson(['available' => false, 'reason' => 'invalid']);
    }

    public function test_checking_menu_codes_does_not_use_up_the_sign_up_limit(): void
    {
        // Each throttle has its own counter: typing a shop name checks the
        // code many times, and the sign-up after it must still go through.
        $this->getJson('/api/public/plans')->assertOk();
        for ($i = 0; $i < 20; $i++) {
            $this->getJson('/api/public/shop-code?code=KOPI'.$i)->assertOk();
        }

        $this->postJson('/api/register', [
            'account_type' => 'shop', 'name' => 'Hafiz', 'email' => 'owner@example.test', 'password' => 'secret-pass-1',
            'shop_name' => 'Kopi', 'initial' => 'KOPI', 'business_type' => 'food_beverage',
        ])->assertCreated();
    }

    public function test_sign_in_without_keep_me_signed_in_gets_a_short_token(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secret-pass-1'), 'role' => 'customer']);

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'secret-pass-1', 'remember' => false])->assertOk();
        $this->assertTrue($user->tokens()->first()->expires_at->between(now()->addHours(11), now()->addHours(13)));
    }

    public function test_sign_in_keeps_the_token_by_default(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secret-pass-1'), 'role' => 'customer']);

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'secret-pass-1'])->assertOk();
        $this->assertNull($user->tokens()->first()->expires_at);
    }
}
