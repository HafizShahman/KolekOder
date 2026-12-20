<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\ShopStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CounterPaymentSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): Shop
    {
        $shop = Shop::factory()->create();
        Sanctum::actingAs($shop->user);

        return $shop;
    }

    public function test_card_and_qr_are_off_until_the_shop_turns_them_on(): void
    {
        $shop = $this->owner();

        $this->getJson('/api/shop/settings/payments')->assertOk()
            ->assertJsonPath('counter_card', false)->assertJsonPath('counter_qr', false)->assertJsonPath('duitnow_qr', null);

        $this->putJson('/api/shop/settings/payments', ['counter_card' => true])->assertOk()->assertJsonPath('counter_card', true);
        $this->assertTrue($shop->fresh()->counter_card);
    }

    public function test_qr_cannot_be_turned_on_without_an_image(): void
    {
        $this->owner();

        $this->putJson('/api/shop/settings/payments', ['counter_qr' => true])->assertStatus(422)->assertJsonValidationErrors('counter_qr');
    }

    public function test_shop_uploads_replaces_and_removes_its_qr(): void
    {
        Storage::fake('public');
        $shop = $this->owner();

        $first = $this->postJson('/api/shop/settings/payments/qr', ['qr' => UploadedFile::fake()->image('qr.png', 300, 300)])->assertOk();
        $path = $shop->fresh()->duitnow_qr_path;
        Storage::disk('public')->assertExists($path);
        $this->assertStringContainsString('duitnow-qr/', $first->json('duitnow_qr'));

        $this->putJson('/api/shop/settings/payments', ['counter_qr' => true])->assertOk()->assertJsonPath('counter_qr', true);

        $this->postJson('/api/shop/settings/payments/qr', ['qr' => UploadedFile::fake()->image('new.png', 300, 300)])->assertOk();
        Storage::disk('public')->assertMissing($path);

        $this->deleteJson('/api/shop/settings/payments/qr')->assertOk()->assertJsonPath('counter_qr', false)->assertJsonPath('duitnow_qr', null);
        $this->assertNull($shop->fresh()->duitnow_qr_path);
        $this->postJson('/api/shop/settings/payments/qr', ['qr' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertStatus(422);
    }

    public function test_a_cashier_cannot_change_payment_settings(): void
    {
        $shop = Shop::factory()->create();
        $cashier = ShopStaff::factory()->for($shop)->role('cashier')->create();
        Sanctum::actingAs($cashier->user);

        $this->putJson('/api/shop/settings/payments', ['counter_card' => true])->assertForbidden();
        $this->postJson('/api/shop/settings/payments/qr', [])->assertForbidden();
    }

    public function test_qr_images_are_served_from_the_storage_route(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('duitnow-qr/1-abc.png', 'png');

        $this->get('/storage/duitnow-qr/1-abc.png')->assertOk();
    }
}
