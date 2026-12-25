<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Kernel;
use App\Core\PageCache;
use App\Models\CatalogRepository;
use App\Services\Content;
use App\Services\FilePageCacheInvalidator;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\HttpTestCase;

final class CacheInvalidationTest extends HttpTestCase
{
    private string $uploadsDir = '';

    private string $cacheDir = '';

    private int $placeSeq = 0;

    public function setUp(): void
    {
        parent::setUp();
        Config::instance()->set('env', 'test');

        $storage = rtrim((string) config('paths.storage'), '/');
        $this->cacheDir = $storage . '/tmp/cache-inv-' . bin2hex(random_bytes(4));
        if (!mkdir($this->cacheDir, 0750, true) && !is_dir($this->cacheDir)) {
            $this->fail('Cannot create cache dir: ' . $this->cacheDir);
        }

        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/cache-inv-' . bin2hex(random_bytes(4));
        if (!mkdir($this->uploadsDir, 0755, true) && !is_dir($this->uploadsDir)) {
            $this->fail('Cannot create uploads dir: ' . $this->uploadsDir);
        }

        $this->seed();
        $this->clock('2026-12-24T12:00:00+00:00');
        $this->bindPageCache();
    }

    public function tearDown(): void
    {
        if ($this->cacheDir !== '' && is_dir($this->cacheDir)) {
            $this->removeTree($this->cacheDir);
        }
        if ($this->uploadsDir !== '' && is_dir($this->uploadsDir)) {
            $this->removeTree($this->uploadsDir);
        }
        parent::tearDown();
    }

    public function testContentSavePurges(): void
    {
        $this->warmPublicPages();

        $this->actingAsAdmin();
        $get = $this->get('/api/admin/content/groups/home.hero')->assertStatus(200)->json()['data'];
        $values = $this->valuesFromGroup($get);
        $values['home.promo.title'] = 'Кеш тест промоция';
        $this->postJson('/api/admin/content/groups/home.hero', [
            'version' => $get['version'],
            'values' => $values,
            'images' => new \stdClass(),
        ])->assertStatus(200);

        $home = $this->assertCacheMiss('/');
        $this->assertStringContains('Кеш тест промоция', $home);
    }

    public function testProductSavePurges(): void
    {
        $this->warmPublicPages();

        $this->actingAsAdmin();
        $json = $this->loadPocket();
        $json['name'] = 'Покет пружинен (кеш)';
        $this->postJson('/api/admin/products/' . $json['id'], $json)->assertStatus(200);

        $body = $this->assertCacheMiss($this->productPath('pocket'));
        $this->assertStringContains('Покет пружинен (кеш)', $body);
    }

    public function testProductArchivePurges(): void
    {
        $this->warmPublicPages();
        $this->get($this->productPath('pocket'))->assertHeader('X-Cache', 'HIT');

        $this->actingAsAdmin();
        $id = (int) $this->db()->scalar('SELECT id FROM products WHERE slug = :s', ['s' => 'pocket']);
        $this->postJson('/api/admin/products/' . $id . '/archive', [])->assertStatus(200);

        $res = $this->get($this->productPath('pocket'));
        $res->assertStatus(404);
        $this->assertNull($this->headerValue($res->response()->headers(), 'X-Cache'));
    }

    public function testCategorySavePurges(): void
    {
        $this->warmPublicPages();

        $this->actingAsAdmin();
        $id = $this->categoryId('mattresses');
        $cat = $this->get('/api/admin/categories/' . $id)->assertStatus(200)->json()['data'];
        $this->postJson('/api/admin/categories/' . $id, [
            'name' => 'Матраци кеш',
            'slug' => $cat['slug'],
            'description' => $cat['description'],
            'imageId' => $cat['image']['id'] ?? null,
            'alt' => $cat['alt'] ?? '',
            'productIds' => $cat['productIds'] ?? [],
            'updatedAt' => $cat['updatedAt'],
        ])->assertStatus(200);

        $listing = $this->assertCacheMiss($this->categoryPath('mattresses'));
        $this->assertStringContains('Матраци кеш', $listing);
    }

    public function testCategoryOrderPurges(): void
    {
        $this->warmPublicPages();

        $this->actingAsAdmin();
        $list = $this->get('/api/admin/categories')->assertStatus(200)->json()['data'];
        $active = array_values(array_filter($list, static fn (array $c): bool => empty($c['archived'])));
        $ids = array_map(static fn (array $c): int => (int) $c['id'], $active);
        $kidsId = $this->categoryId('kids');
        $ids = array_values(array_filter($ids, static fn (int $id): bool => $id !== $kidsId));
        array_unshift($ids, $kidsId);
        $this->postJson('/api/admin/categories/order', ['ids' => $ids])->assertStatus(200);

        $home = $this->assertCacheMiss('/');
        if (!preg_match('/id="storefront-nav"(.*?)<\/nav>/s', $home, $m)) {
            $this->fail('nav missing');
        }
        if (!preg_match_all('/data-category="([^"]+)"/', $m[1], $links)) {
            $this->fail('nav links missing');
        }
        $slugs = array_values(array_filter(
            $links[1],
            static fn (string $s): bool => !in_array($s, ['home', 'all', 'offers'], true)
        ));
        $this->assertSame('kids', $slugs[0] ?? null);
    }

    public function testCategoryArchivePurges(): void
    {
        $this->warmPublicPages();

        $this->actingAsAdmin();
        $kidsId = $this->categoryId('kids');
        $this->postJson('/api/admin/categories/' . $kidsId . '/archive', [])->assertStatus(200);

        $home = $this->assertCacheMiss('/');
        $this->assertFalse((bool) preg_match('/data-category="kids"/', $home));
    }

    public function testHomeSavePurges(): void
    {
        $this->warmPublicPages();

        $this->actingAsAdmin();
        $current = $this->get('/api/admin/home')->assertStatus(200)->json()['data'];
        $this->postJson('/api/admin/home', [
            'sections' => $current['sections'],
            'hidden' => ['guides'],
            'featured' => $this->idsFromPayload($current['featured'] ?? []),
            'popular' => $this->idsFromPayload($current['popular'] ?? []),
            'updatedAt' => $current['updatedAt'],
        ])->assertStatus(200);

        $home = $this->assertCacheMiss('/');
        $this->assertFalse(str_contains($home, 'class="section-068"'), 'guides should be hidden after purge');
    }

    public function testImageCutoutPurges(): void
    {
        $this->warmPublicPages();
        $before = $this->get($this->productPath('pocket'))->assertHeader('X-Cache', 'HIT')->body();
        $hadCutout = str_contains($before, 'isolated-photo');

        $imageId = (int) $this->db()->scalar(
            'SELECT pi.image_id
             FROM product_images pi
             INNER JOIN products p ON p.id = pi.product_id
             WHERE p.slug = :s AND pi.role = \'main\'
             LIMIT 1',
            ['s' => 'pocket']
        );
        $this->assertTrue($imageId > 0);

        $this->actingAsAdmin();
        $this->postJson('/api/admin/images/' . $imageId . '/cutout', [
            'isCutout' => !$hadCutout,
        ])->assertStatus(200);

        $after = $this->assertCacheMiss($this->productPath('pocket'));
        $this->assertSame(!$hadCutout, str_contains($after, 'isolated-photo'));
    }

    public function testOrderUpdateDoesNotPurge(): void
    {
        $this->warmPublicPages();
        $warmed = $this->get($this->productPath('pocket'))->assertHeader('X-Cache', 'HIT')->body();

        $ref = $this->placeOrder();
        $id = (int) $this->db()->scalar('SELECT id FROM orders WHERE reference = :r', ['r' => $ref]);
        $this->actingAsAdmin();
        $detail = $this->get('/api/admin/orders/' . $id)->assertStatus(200)->json()['data'];
        $this->postJson('/api/admin/orders/' . $id, [
            'status' => 'confirmed',
            'adminNote' => 'Кеш тест',
            'shipmentReference' => '',
            'updatedAt' => $detail['updatedAt'],
        ])->assertStatus(200);

        $still = $this->get($this->productPath('pocket'))->assertStatus(200);
        $still->assertHeader('X-Cache', 'HIT');
        $this->assertSame($warmed, $still->body());
    }

    private function warmPublicPages(): void
    {
        $this->get('/')->assertStatus(200);
        $this->get($this->productPath('pocket'))->assertStatus(200);
        $this->get($this->categoryPath('mattresses'))->assertStatus(200);

        $this->get('/')->assertHeader('X-Cache', 'HIT');
        $this->get($this->productPath('pocket'))->assertHeader('X-Cache', 'HIT');
        $this->get($this->categoryPath('mattresses'))->assertHeader('X-Cache', 'HIT');
    }

    private function assertCacheMiss(string $path): string
    {
        $res = $this->get($path)->assertStatus(200);
        $this->assertNull(
            $this->headerValue($res->response()->headers(), 'X-Cache'),
            $path . ' should miss after admin write'
        );
        return $res->body();
    }

    private function bindPageCache(): void
    {
        $dir = $this->cacheDir;
        $container = Kernel::instance()->container();
        $container->set(
            PageCache::class,
            static function ($c) use ($dir): PageCache {
                return new PageCache($dir, $c->get(Clock::class), 2000, true);
            }
        );
        $container->set(
            \App\Services\CacheInvalidator::class,
            static function ($c): \App\Services\CacheInvalidator {
                return new FilePageCacheInvalidator($c->get(PageCache::class));
            }
        );
        // Editors may already be cached against NullCacheInvalidator from clock().
        $container->set(
            \App\Services\ContentEditor::class,
            static fn ($c) => new \App\Services\ContentEditor(
                $c->get(\App\Services\Content::class),
                $c->get(\App\Models\ContentRepository::class),
                $c->get(\App\Models\ImageRepository::class),
                $c->get(\App\Models\AuditLog::class),
                $c->get(\App\Core\Database::class),
                $c->get(\App\Services\CacheInvalidator::class),
            )
        );
        $container->set(
            \App\Services\ProductEditor::class,
            static fn ($c) => new \App\Services\ProductEditor(
                $c->get(\App\Core\Database::class),
                $c->get(\App\Models\ProductRepository::class),
                $c->get(\App\Models\CatalogRepository::class),
                $c->get(\App\Models\ImageRepository::class),
                $c->get(\App\Models\AuditLog::class),
                $c->get(\App\Services\CacheInvalidator::class),
                $c->get(Clock::class),
            )
        );
        $container->set(
            \App\Services\CategoryEditor::class,
            static fn ($c) => new \App\Services\CategoryEditor(
                $c->get(\App\Core\Database::class),
                $c->get(\App\Models\CategoryRepository::class),
                $c->get(\App\Models\CatalogRepository::class),
                $c->get(\App\Models\ImageRepository::class),
                $c->get(\App\Models\AuditLog::class),
                $c->get(\App\Services\CacheInvalidator::class),
                $c->get(Clock::class),
            )
        );
        $container->set(
            \App\Services\HomeEditor::class,
            static fn ($c) => new \App\Services\HomeEditor(
                $c->get(\App\Core\Database::class),
                $c->get(\App\Models\SettingsRepository::class),
                $c->get(\App\Models\AuditLog::class),
                $c->get(\App\Services\CacheInvalidator::class),
            )
        );
    }

    /** @return array<string, mixed> */
    private function loadPocket(): array
    {
        $id = (int) $this->db()->scalar('SELECT id FROM products WHERE slug = :s', ['s' => 'pocket']);
        $data = $this->get('/api/admin/products/' . $id)->assertStatus(200)->json()['data'] ?? null;
        $this->assertTrue(is_array($data));
        return $data;
    }

    private function categoryId(string $slug): int
    {
        $id = $this->db()->scalar('SELECT id FROM categories WHERE slug = :s', ['s' => $slug]);
        $this->assertTrue(is_int($id) || (is_string($id) && ctype_digit($id)));
        return (int) $id;
    }

    /**
     * @param array<string, mixed> $group
     * @return array<string, string>
     */
    private function valuesFromGroup(array $group): array
    {
        $values = [];
        foreach ($group['sections'] ?? [] as $section) {
            foreach ($section['fields'] ?? [] as $field) {
                $values[(string) $field['key']] = (string) $field['value'];
            }
        }
        return $values;
    }

    /**
     * @param mixed $items
     * @return list<int>
     */
    private function idsFromPayload(mixed $items): array
    {
        if (!is_array($items)) {
            return [];
        }
        $out = [];
        foreach ($items as $item) {
            if (is_array($item) && isset($item['id'])) {
                $out[] = (int) $item['id'];
            } elseif (is_int($item) || (is_string($item) && ctype_digit($item))) {
                $out[] = (int) $item;
            }
        }
        return $out;
    }

    /** @param array<string, mixed> $overrides */
    private function placeOrder(array $overrides = []): string
    {
        $this->db()->run('DELETE FROM rate_limits');
        $this->placeSeq++;
        $payload = array_merge([
            'name' => 'Иван Петров',
            'phone' => '0888123456',
            'email' => 'ivan@example.com',
            'deliveryMethod' => 'delivery',
            'city' => 'София',
            'postalCode' => '1000',
            'address' => 'ул. Витоша 1',
            'notes' => '',
            'acknowledged' => true,
            'items' => [
                ['slug' => 'pocket', 'size' => '160/200', 'quantity' => 2],
            ],
            'quotedTotalCents' => 89850,
            'requestId' => sprintf('aaaaaaaa-bbbb-4ccc-8ddd-%012d', $this->placeSeq),
        ], $overrides);

        $response = $this->postJson('/api/orders', $payload, [
            'Origin' => $this->appOrigin(),
        ]);
        $response->assertStatus(200);
        return (string) ($response->json()['data']['reference'] ?? '');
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
        Kernel::instance()->container()->set(
            Content::class,
            static fn (): Content => $content
        );
    }

    /** @param array<string, string> $headers */
    private function headerValue(array $headers, string $name): ?string
    {
        foreach ($headers as $headerName => $headerValue) {
            if (strcasecmp($headerName, $name) === 0) {
                return $headerValue;
            }
        }
        return null;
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
