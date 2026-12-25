<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Models\CatalogRepository;
use App\Services\Content;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\HttpTestCase;

final class ProductPageTest extends HttpTestCase
{
    private string $uploadsDir = '';

    public function setUp(): void
    {
        parent::setUp();
        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/product-page-' . bin2hex(random_bytes(4));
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

    public function testPocketDefault(): void
    {
        $body = $this->get($this->productPath('pocket'))->assertStatus(200)->body();
        $this->assertStringContains('449,25', $body);
        $this->assertStringContains('599,00', $body);
        $this->assertStringContains('−25%', $body);
        $this->assertStringContains('Спестявате 149,75', $body);
        $this->assertStringContains('Цена с ДДС за 160 × 200 см', $body);
        $this->assertStringContains('37,44', $body);
        $this->assertTrue(
            (bool) preg_match('/name="size"\s+value="160\/200"[^>]*aria-pressed="true"|aria-pressed="true"[^>]*name="size"\s+value="160\/200"/', $body),
            '160/200 should be pressed'
        );
        $this->assertStringContains('Избран размер', $body);
    }

    public function testSizeParam(): void
    {
        $body = $this->get($this->productPath('pocket') . '?size=90/200')->assertStatus(200)->body();
        $this->assertStringContains('269,25', $body);
    }

    public function testUnsized(): void
    {
        $body = $this->get($this->productPath('storage-bed'))->assertStatus(200)->body();
        $this->assertTrue(
            (bool) preg_match('/id="product-sizes"[^>]*\bhidden\b/', $body),
            '#product-sizes should be hidden'
        );
        $this->assertStringContains('391,20', $body);
    }

    public function testMadeToOrder(): void
    {
        $this->get($this->productPath('corner-sofa'))
            ->assertStatus(200)
            ->assertSee('По поръчка · 10–15 дни');
    }

    public function testArchivedIs404(): void
    {
        $this->db()->run(
            'UPDATE products SET archived_at = :at WHERE slug = :slug',
            ['at' => (new Clock())->nowDb(), 'slug' => 'latex']
        );
        $this->get($this->productPath('latex'))
            ->assertStatus(404)
            ->assertSee('Продуктът не е намерен');
    }

    public function testUnpricedProductHasNoPriceOrOffer(): void
    {
        $this->db()->run(
            'UPDATE product_variants v JOIN products p ON p.id = v.product_id
             SET v.regular_price_cents = 0 WHERE p.slug = :slug',
            ['slug' => 'latex']
        );
        $body = $this->get($this->productPath('latex'))->assertStatus(200)->body();
        $this->assertStringContains('Цена при запитване', $body);
        $this->assertStringNotContains('id="p-price"', $body);
        $this->assertStringNotContains('"offers":', $body);

        $listing = $this->get('/search?q=latex')->assertStatus(200)->body();
        $this->assertStringNotContains($this->productPath('latex'), $listing);
    }

    public function testProductDataJson(): void
    {
        $body = $this->get($this->productPath('pocket'))->assertStatus(200)->body();
        if (!preg_match('/<script type="application\/json" id="product-data">(.*?)<\/script>/s', $body, $m)) {
            $this->fail('product-data JSON missing');
        }
        /** @var array{slug: string, variants: list<array{size: ?string, priceCents: int}>, selected: ?string} $data */
        $data = json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('pocket', $data['slug']);
        $this->assertCount(6, $data['variants']);
        $found = null;
        foreach ($data['variants'] as $variant) {
            if (($variant['size'] ?? null) === '82/190') {
                $found = $variant['priceCents'];
                break;
            }
        }
        $this->assertSame(24675, $found);
    }

    public function testRelated(): void
    {
        $raw = file_get_contents(APP_ROOT . '/tests/fixtures/demo-parity.json');
        if ($raw === false) {
            $this->fail('Missing demo-parity.json');
        }
        /** @var array{related: array<string, list<string>>} $parity */
        $parity = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $expected = $parity['related']['pocket'];

        $body = $this->get($this->productPath('pocket'))->assertStatus(200)->body();
        if (!preg_match('/id="related-section"(.*?)<\/section>/s', $body, $m)) {
            $this->fail('related-section missing');
        }
        preg_match_all('/href="\/product\/(\d{9})/', $m[1], $hrefs);
        $slugs = [];
        foreach ($hrefs[1] as $publicId) {
            $slugs[] = (string) $this->db()->scalar(
                'SELECT slug FROM products WHERE public_id = :p',
                ['p' => (int) $publicId]
            );
        }
        $this->assertSame($expected, $slugs);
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
