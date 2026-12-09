<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Product;
use App\Support\PublicMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_media_and_storage_routes_serve_public_disk_images_without_symlink(): void
    {
        Storage::fake('public');
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=');
        Storage::disk('public')->put('products/coca-cola.png', $pngBytes);
        Storage::disk('public')->put('events/qr/EVT-TEST.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        $mediaResponse = $this->get('/media/products/coca-cola.png');
        $mediaResponse->assertOk();
        $mediaResponse->assertHeader('Content-Type', 'image/png');

        $storageFallback = $this->get('/storage/products/coca-cola.png');
        $storageFallback->assertOk();
        $storageFallback->assertHeader('Content-Type', 'image/png');

        $svgResponse = $this->get('/media/events/qr/EVT-TEST.svg');
        $svgResponse->assertOk();
        $this->assertStringStartsWith('image/svg+xml', (string) $svgResponse->headers->get('Content-Type'));
    }

    public function test_media_route_blocks_traversal_and_dotfiles(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('.gitignore', "*\n");

        $this->get('/media/.gitignore')->assertNotFound();
        $this->get('/media/../.env')->assertNotFound();
        $this->get('/media/products/missing.png')->assertNotFound();
    }

    public function test_product_and_event_urls_use_current_host_and_ignore_stale_app_url(): void
    {
        config(['app.url' => 'http://stale-localhost.test/spot_pos/public']);

        $product = Product::create([
            'name' => 'Coca Cola',
            'image' => 'products/coca-cola-test.png',
            'price' => 40,
            'gst_percentage' => 5,
            'discount_percentage' => 0,
            'stock_status' => Product::STOCK_IN_STOCK,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $event = Event::create([
            'code' => 'EVT-MEDIA01',
            'name' => 'Live Event',
            'place' => 'Main Hall',
            'address' => '123 Main Street',
            'phone_number' => '9876543210',
            'qr_payload' => 'https://live.example.com/shop?event=EVT-MEDIA01',
            'qr_code_path' => 'events/qr/EVT-MEDIA01.svg',
            'is_active' => true,
        ]);

        $event->products()->attach($product->id, ['stock_status' => Product::STOCK_IN_STOCK]);

        $this->assertSame('/media/products/coca-cola-test.png', $product->image_url);
        $this->assertStringContainsString('/media/events/qr/EVT-MEDIA01.svg?v=', (string) $event->qr_code_url);
        $this->assertStringNotContainsString('stale-localhost.test', (string) $event->qr_code_url);
        $this->assertSame('https://cdn.example.com/img.png', PublicMedia::url('https://cdn.example.com/img.png'));
        $this->assertNull(PublicMedia::url(null));
        $this->assertNull(PublicMedia::url('../secret'));

        $shopResponse = $this->get('https://live-pos.example.com/shop?event=EVT-MEDIA01');
        $shopResponse->assertOk();
        $shopResponse->assertSee('/media/products/coca-cola-test.png', false);
        $shopResponse->assertDontSee('stale-localhost.test', false);
    }
}
