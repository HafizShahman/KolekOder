<?php

namespace Tests\Feature;

use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiVersioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_legacy_api_route_has_a_v1_twin(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($r) => implode('|', $r->methods()).' '.$r->uri());

        $legacy = $routes->filter(fn ($r) => str_contains($r, ' api/')
            && ! str_contains($r, ' api/v1/')
            && ! str_contains($r, 'broadcasting'));

        $this->assertNotEmpty($legacy);
        foreach ($legacy as $route) {
            $this->assertContains(str_replace(' api/', ' api/v1/', $route), $routes, "{$route} has no /api/v1 twin");
        }
    }

    public function test_v1_and_legacy_answer_the_same(): void
    {
        $shop = Shop::factory()->create(['initial' => 'KOPI']);

        $this->assertSame(
            $this->getJson('/api/public/shop/KOPI')->json(),
            $this->getJson('/api/v1/public/shop/KOPI')->json(),
        );
        $this->actingAs($shop->user, 'sanctum')->getJson('/api/v1/shop/orders')->assertOk();
    }
}
