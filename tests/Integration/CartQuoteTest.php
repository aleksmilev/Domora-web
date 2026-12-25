<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Models\CatalogRepository;
use App\Services\Content;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\HttpTestCase;

final class CartQuoteTest extends HttpTestCase
{
    private string $uploadsDir = '';

    public function setUp(): void
    {
        parent::setUp();
        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/cart-quote-' . bin2hex(random_bytes(4));
        if (!mkdir($this->uploadsDir, 0755, true) && !is_dir($this->uploadsDir)) {
            $this->fail('Cannot create uploads dir: ' . $this->uploadsDir);
        }
        $this->seed();
        $this->clock('2026-12-24T12:00:00+00:00');
    }

    public function tearDown(): void
    {
        if ($this->uploadsDir !== '' && is_dir($this->uploadsDir)) {
            $this->removeTree($this->uploadsDir);
        }
        parent::tearDown();
    }

    public function testQuotesPocketSize(): void
    {
        $response = $this->quote([[
            'slug' => 'pocket',
            'size' => '160/200',
            'quantity' => 2,
        ]]);
        $response->assertStatus(200);
        $response->assertHeader('Cache-Control', 'no-store');
        $data = $response->json()['data'] ?? [];
        $this->assertSame(2, $data['count'] ?? null);
        $this->assertSame(89850, $data['totalCents'] ?? null);
        $this->assertCount(1, $data['lines'] ?? []);
        $line = $data['lines'][0];
        $this->assertSame(44925, $line['unitCents'] ?? null);
        $this->assertSame(89850, $line['lineCents'] ?? null);
        $this->assertSame($this->productPath('pocket') . '?size=160/200', $line['url'] ?? null);
        $this->assertSame('pocket|160/200', $line['key'] ?? null);
    }

    public function testZeroPriceVariantIsNeverQuoted(): void
    {
        $this->db()->run('UPDATE product_variants SET regular_price_cents = 0, discount_kind = NULL, discount_value = 0');
        $response = $this->quote([['slug' => 'pocket', 'size' => '160/200', 'quantity' => 1]]);
        $response->assertStatus(200);
        $data = $response->json()['data'] ?? [];
        $this->assertSame([], $data['lines'] ?? null);
        $this->assertCount(1, $data['unavailable'] ?? []);
        $this->assertSame(0, $data['totalCents'] ?? null);
    }

    public function testMergesDuplicatesAndCaps(): void
    {
        $response = $this->quote([
            ['slug' => 'pocket', 'size' => '160/200', 'quantity' => 60],
            ['slug' => 'pocket', 'size' => '160/200', 'quantity' => 50],
        ]);
        $response->assertStatus(200);
        $lines = $response->json()['data']['lines'] ?? [];
        $this->assertCount(1, $lines);
        $this->assertSame(99, $lines[0]['quantity'] ?? null);
    }

    public function testDropsInvalid(): void
    {
        $response = $this->quote([
            ['slug' => 'pocket', 'size' => '160/200', 'quantity' => 0],
            ['slug' => 'pocket', 'size' => '160/200', 'quantity' => '2'],
            ['slug' => 5, 'size' => '160/200', 'quantity' => 1],
            ['slug' => 'pocket', 'size' => '160/200', 'quantity' => 1],
        ]);
        $response->assertStatus(200);
        $data = $response->json()['data'] ?? [];
        $this->assertCount(1, $data['lines'] ?? []);
        $this->assertSame(1, $data['count'] ?? null);
        $this->assertSame(44925, $data['totalCents'] ?? null);
    }

    public function testMax50Lines(): void
    {
        $items = [];
        for ($i = 0; $i < 51; $i++) {
            $items[] = ['slug' => 'line-' . $i, 'size' => null, 'quantity' => 1];
        }
        $response = $this->quote($items);
        $response->assertStatus(200);
        $data = $response->json()['data'] ?? [];
        $total = count($data['lines'] ?? []) + count($data['unavailable'] ?? []);
        $this->assertSame(50, $total);
    }

    public function testUnsizedNeedsNullSize(): void
    {
        $response = $this->quote([[
            'slug' => 'storage-bed',
            'size' => '160/200',
            'quantity' => 1,
        ]]);
        $response->assertStatus(200);
        $data = $response->json()['data'] ?? [];
        $this->assertSame([], $data['lines'] ?? null);
        $this->assertCount(1, $data['unavailable'] ?? []);
        $this->assertSame('storage-bed', $data['unavailable'][0]['slug'] ?? null);
        $this->assertSame('Продуктът вече не е наличен.', $data['unavailable'][0]['reason'] ?? null);
        $this->assertSame(0, $data['totalCents'] ?? null);
    }

    public function testArchivedUnavailable(): void
    {
        $this->db()->run(
            'UPDATE products SET archived_at = :at WHERE slug = :slug',
            ['at' => (new Clock())->nowDb(), 'slug' => 'pillow']
        );

        $response = $this->quote([[
            'slug' => 'pillow',
            'size' => null,
            'quantity' => 2,
        ]]);
        $response->assertStatus(200);
        $data = $response->json()['data'] ?? [];
        $this->assertSame([], $data['lines'] ?? null);
        $this->assertSame('pillow', $data['unavailable'][0]['slug'] ?? null);
        $this->assertSame(0, $data['totalCents'] ?? null);
        $this->assertSame(0, $data['count'] ?? null);
    }

    public function testRateLimited(): void
    {
        $payload = ['items' => [['slug' => 'pocket', 'size' => '160/200', 'quantity' => 1]]];
        $headers = ['Origin' => $this->appOrigin()];
        for ($i = 0; $i < 60; $i++) {
            $this->postJson('/api/cart/quote', $payload, $headers)->assertStatus(200);
        }
        $this->postJson('/api/cart/quote', $payload, $headers)->assertStatus(429);
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function quote(array $items): \App\Testing\TestResponse
    {
        return $this->postJson('/api/cart/quote', ['items' => $items], [
            'Origin' => $this->appOrigin(),
        ]);
    }

    private function seed(): void
    {
        $db = $this->db();
        $clock = new Clock();
        $images = new SeedImages(
            $db,
            $clock,
            $this->uploadsDir,
            APP_ROOT . '/demo/assets/images'
        );
        (new DemoSeeder(
            $db,
            $clock,
            $images,
            $this->uploadsDir,
            APP_ROOT . '/database/seed/demo-catalog.json',
            APP_ROOT . '/database/seed/demo-extras.php'
        ))->run(true);
        (new CatalogRepository($db))->reindexSearchText();
        /** @var array{keys: array<string, mixed>, images: array<string, mixed>, groups: array<string, mixed>} $registry */
        $registry = require APP_ROOT . '/app/Content/registry.php';
        $content = new Content(new \App\Models\ContentRepository($db), $registry);
        \App\Core\Kernel::instance()->container()->set(
            Content::class,
            static fn (): Content => $content
        );
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->removeTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
