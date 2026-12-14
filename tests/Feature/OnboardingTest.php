<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\ShopStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_shop_is_not_onboarded_until_the_owner_finishes(): void
    {
        $this->postJson('/api/v1/register', [
            'name' => 'Amir', 'email' => 'amir@example.test', 'password' => 'password123', 'password_confirmation' => 'password123',
            'account_type' => 'shop', 'shop_name' => 'Burger Sempoi', 'initial' => 'burger',
        ])->assertSuccessful();
        $shop = Shop::firstWhere('initial', 'burger');
        $this->assertNull($shop->onboarded_at);

        $cashier = ShopStaff::factory()->for($shop)->role('cashier')->create();
        Sanctum::actingAs($cashier->user);
        $this->postJson('/api/v1/shop/onboarding/finish')->assertForbidden();

        Sanctum::actingAs($shop->user);
        $this->putJson('/api/v1/shop/settings', [])->assertStatus(405);
        $this->postJson('/api/v1/shop/settings', ['shop_name' => 'Burger Sempoi', 'business_type' => 'food_beverage'])->assertOk();
        $this->postJson('/api/v1/shop/onboarding/finish')->assertOk();
        $this->getJson('/api/v1/shop/settings')->assertJsonPath('shop.business_type', 'food_beverage');
        $this->assertNotNull($shop->fresh()->onboarded_at);
    }
}
