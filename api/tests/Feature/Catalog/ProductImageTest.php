<?php

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Images\ImageException;
use App\Domain\Catalog\Images\ImageFetcher;
use App\Domain\Catalog\Images\ProductImageSync;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['images.queue_connection' => 'sync', 'images.block_private_hosts' => false]);
        Storage::fake('public');
        Http::preventStrayRequests();
    }

    private function jpeg(int $w, int $h, array $rgb = [200, 30, 30]): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, ...$rgb));
        ob_start();
        imagejpeg($img);

        return ob_get_clean();
    }

    public function test_downloads_converts_to_webp_and_dedupes(): void
    {
        $big = $this->jpeg(2400, 1600);
        Http::fake([
            'cdn.test/a.jpg' => Http::response($big, 200, ['Content-Type' => 'image/jpeg']),
            'cdn.test/same.jpg' => Http::response($big, 200, ['Content-Type' => 'image/jpeg']),
            'cdn.test/missing.jpg' => Http::response('', 404),
            'cdn.test/html.jpg' => Http::response('<html>nope</html>', 200),
        ]);

        $p = Product::create(['title' => 'Kulaklık', 'images' => [
            'https://cdn.test/a.jpg', 'https://cdn.test/missing.jpg', 'ftp://x/y.jpg', 'https://cdn.test/html.jpg',
        ]]);
        $this->assertSame(3, app(ProductImageSync::class)->sync($p), 'ftp atlanır');

        $imgs = $p->productImages()->get();
        $a = $imgs[0];
        $this->assertSame(ProductImage::DONE, $a->status);
        $this->assertSame([1200, 800], [$a->width, $a->height], 'en-boy korunur, uzun kenar 1200');
        Storage::disk('public')->assertExists($a->path);
        Storage::disk('public')->assertExists(ProductImage::pathFor($a->checksum, 'thumb'));
        $this->assertSame('image/webp', getimagesizefromstring(Storage::disk('public')->get($a->path))['mime']);
        $this->assertSame([400, 267], array_slice(getimagesizefromstring(Storage::disk('public')->get(ProductImage::pathFor($a->checksum, 'thumb'))), 0, 2));

        $this->assertSame(ProductImage::FAILED, $imgs[1]->status);
        $this->assertSame('HTTP 404', $imgs[1]->error);
        $this->assertSame(ProductImage::FAILED, $imgs[2]->status);
        $this->assertSame($p->fresh()->coverUrl(), $a->url('thumb'));

        // Aynı içerik başka üründe: yeniden işlenmez, aynı dosyayı kullanır
        $q = Product::create(['title' => 'Başka', 'images' => ['https://cdn.test/same.jpg']]);
        app(ProductImageSync::class)->sync($q);
        $same = $q->productImages()->first();
        $this->assertSame($a->checksum, $same->checksum);
        $this->assertCount(2, Storage::disk('public')->allFiles('products'));
    }

    public function test_sync_reorders_and_removes_stale_images(): void
    {
        Http::fake(['*' => Http::response($this->jpeg(10, 10))]);
        $p = Product::create(['title' => 'X', 'images' => ['https://cdn.test/1.jpg', 'https://cdn.test/2.jpg']]);
        app(ProductImageSync::class)->sync($p);

        $p->update(['images' => ['https://cdn.test/2.jpg', 'https://cdn.test/3.jpg']]);
        $this->assertSame(1, app(ProductImageSync::class)->sync($p), 'sadece yeni URL indirilir');

        $this->assertSame(
            ['https://cdn.test/2.jpg', 'https://cdn.test/3.jpg'],
            $p->productImages()->pluck('source_url')->all(),
        );
        Http::assertSentCount(3);
    }

    public function test_blocks_private_hosts(): void
    {
        config(['images.block_private_hosts' => true]);
        foreach (['http://127.0.0.1/x.jpg', 'http://169.254.169.254/latest', 'http://10.0.0.5/a.png', 'http://[::1]/a.png'] as $url) {
            try {
                app(ImageFetcher::class)->fetch($url);
                $this->fail("izin verilmemeliydi: {$url}");
            } catch (ImageException) {
                $this->addToAssertionCount(1);
            }
        }
        Http::assertNothingSent();
    }

    public function test_rejects_oversized_dimensions(): void
    {
        config(['images.max_pixels' => 1000]);
        Http::fake(['*' => Http::response($this->jpeg(100, 100))]);
        $p = Product::create(['title' => 'X', 'images' => ['https://cdn.test/huge.jpg']]);
        app(ProductImageSync::class)->sync($p);

        $img = $p->productImages()->first();
        $this->assertSame(ProductImage::FAILED, $img->status);
        $this->assertStringContainsString('100x100', $img->error);
    }

    public function test_move_images_to_another_disk(): void
    {
        Storage::fake('r2');
        Http::fake([
            'cdn.test/3.jpg' => Http::response($this->jpeg(60, 60, [0, 0, 255])),
            '*' => Http::response($this->jpeg(50, 50)),
        ]);
        $p = Product::create(['title' => 'X', 'images' => ['https://cdn.test/1.jpg', 'https://cdn.test/2.jpg']]);
        app(ProductImageSync::class)->sync($p);
        [$a, $b] = $p->productImages()->get()->all();
        $this->assertSame($a->checksum, $b->checksum, 'aynı içerik');

        // Biri kaynakta kaybolmuş olsun
        $lost = Product::create(['title' => 'Y', 'images' => ['https://cdn.test/3.jpg']]);
        app(ProductImageSync::class)->sync($lost);
        $lostImg = $lost->productImages()->first();
        Storage::disk('public')->delete($lostImg->path);

        $this->artisan('catalog:move-images', ['to' => 'r2'])->assertSuccessful();

        Storage::disk('r2')->assertExists($a->path);
        Storage::disk('r2')->assertExists(ProductImage::pathFor($a->checksum, 'thumb'));
        Storage::disk('public')->assertExists($a->path); // kaynak silinmez
        $this->assertSame(ProductImage::PENDING, $lostImg->fresh()->status, 'kayıp görsel yeniden indirilecek');

        // Disk değişince yeniden indirme yeni diske yazar
        config(['images.disk' => 'r2']);
        $this->artisan('catalog:sync-images')->assertSuccessful();
        $this->assertSame(ProductImage::DONE, $lostImg->fresh()->status);
        Storage::disk('r2')->assertExists($lostImg->path);
    }
}
