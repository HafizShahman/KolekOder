<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StoredImageRouteTest extends TestCase
{
    public function test_images_load_even_when_the_web_server_does_not_serve_them(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('product-images/1-abc.jpg', 'jpeg-bytes');

        $res = $this->get('/storage/product-images/1-abc.jpg')->assertOk();
        $this->assertSame('jpeg-bytes', $res->streamedContent());
        $this->assertStringContainsString('max-age=31536000', $res->headers->get('Cache-Control'));
    }

    public function test_only_image_folders_and_plain_names_are_served(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('private/secret.txt', 'x');
        Storage::disk('public')->put('product-images/a.jpg', 'x');

        $this->get('/storage/private/secret.txt')->assertNotFound();
        $this->get('/storage/product-images/../private/secret.txt')->assertNotFound();
        $this->get('/storage/product-images/missing.jpg')->assertNotFound();
    }
}
