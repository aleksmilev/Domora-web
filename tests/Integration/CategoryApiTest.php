<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Core\Config;
use App\Models\CatalogRepository;
use App\Services\Content;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\HttpTestCase;

final class CategoryApiTest extends HttpTestCase
{
    private string $uploadsDir = '';

    public function setUp(): void
    {
        parent::setUp();
        Config::instance()->set('env', 'test');

        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/category-api-' . bin2hex(random_bytes(4));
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

    public function testReservedSlug(): void
    {
        $this->actingAsAdmin();
        $response = $this->postJson('/api/admin/categories', [
            'name' => 'Оферти',
            'slug' => 'offers',
            'description' => 'Описание на категорията',
            'imageId' => null,
            'alt' => '',
            'productIds' => [],
        ]);
        $response->assertStatus(422);
        $this->assertSame('slug', $response->json()['field'] ?? null);
        $this->assertSame(
            'Изберете уникален URL адрес с латински букви, цифри и тирета.',
            $response->json()['error'] ?? null
        );
    }

    public function testSlugUnique(): void
    {
        $this->actingAsAdmin();
        $response = $this->postJson('/api/admin/categories', [
            'name' => 'Други матраци',
            'slug' => 'mattresses',
            'description' => 'Описание на категорията',
            'imageId' => null,
            'alt' => '',
            'productIds' => [],
        ]);
        $response->assertStatus(422);
        $this->assertSame('slug', $response->json()['field'] ?? null);
        $this->assertSame(
            'Изберете уникален URL адрес с латински букви, цифри и тирета.',
            $response->json()['error'] ?? null
        );
    }

    public function testMembershipPrimaryMoves(): void
    {
        $this->actingAsAdmin();
        $pocketId = $this->productId('pocket');
        $mattressesId = $this->categoryId('mattresses');
        $accessoriesId = $this->categoryId('accessories');

        // Ensure pocket is in both mattresses and accessories, primary mattresses.
        $this->db()->run(
            'INSERT IGNORE INTO product_categories (product_id, category_id) VALUES (:p, :c)',
            ['p' => $pocketId, 'c' => $accessoriesId]
        );
        $this->db()->run(
            'UPDATE products SET primary_category_id = :c WHERE id = :p',
            ['c' => $mattressesId, 'p' => $pocketId]
        );

        $cat = $this->get('/api/admin/categories/' . $mattressesId)->assertStatus(200)->json()['data'];
        $productIds = array_values(array_filter(
            array_map('intval', $cat['productIds'] ?? []),
            static fn (int $id): bool => $id !== $pocketId
        ));

        $this->postJson('/api/admin/categories/' . $mattressesId, [
            'name' => $cat['name'],
            'slug' => $cat['slug'],
            'description' => $cat['description'],
            'imageId' => $cat['image']['id'] ?? null,
            'alt' => $cat['alt'] ?? '',
            'productIds' => $productIds,
            'updatedAt' => $cat['updatedAt'],
        ])->assertStatus(200);

        $primary = $this->db()->scalar(
            'SELECT primary_category_id FROM products WHERE id = :id',
            ['id' => $pocketId]
        );
        $this->assertSame($accessoriesId, (int) $primary);

        // Remove accessories membership too → primary NULL.
        $acc = $this->get('/api/admin/categories/' . $accessoriesId)->assertStatus(200)->json()['data'];
        $accIds = array_values(array_filter(
            array_map('intval', $acc['productIds'] ?? []),
            static fn (int $id): bool => $id !== $pocketId
        ));
        $this->postJson('/api/admin/categories/' . $accessoriesId, [
            'name' => $acc['name'],
            'slug' => $acc['slug'],
            'description' => $acc['description'],
            'imageId' => $acc['image']['id'] ?? null,
            'alt' => $acc['alt'] ?? '',
            'productIds' => $accIds,
            'updatedAt' => $acc['updatedAt'],
        ])->assertStatus(200);

        $primary2 = $this->db()->scalar(
            'SELECT primary_category_id FROM products WHERE id = :id',
            ['id' => $pocketId]
        );
        $this->assertNull($primary2);
    }

    public function testOrderAffectsNav(): void
    {
        $this->actingAsAdmin();
        $list = $this->get('/api/admin/categories')->assertStatus(200)->json()['data'];
        $this->assertTrue(is_array($list));
        $active = array_values(array_filter($list, static fn (array $c): bool => empty($c['archived'])));
        $ids = array_map(static fn (array $c): int => (int) $c['id'], $active);
        $kidsId = $this->categoryId('kids');
        $ids = array_values(array_filter($ids, static fn (int $id): bool => $id !== $kidsId));
        array_unshift($ids, $kidsId);

        $this->postJson('/api/admin/categories/order', ['ids' => $ids])->assertStatus(200);

        $nav = $this->get('/')->assertStatus(200)->body();
        if (!preg_match(
            '/id="storefront-nav"(.*?)<\/nav>/s',
            $nav,
            $m
        )) {
            $this->fail('nav missing');
        }
        if (!preg_match_all('/data-category="([^"]+)"[^>]*>([^<]+)</', $m[1], $links, PREG_SET_ORDER)) {
            $this->fail('nav links missing');
        }
        $categoryLinks = [];
        foreach ($links as $link) {
            $slug = $link[1];
            if (in_array($slug, ['home', 'all', 'offers'], true)) {
                continue;
            }
            $categoryLinks[] = [$slug, trim($link[2])];
        }
        $this->assertTrue($categoryLinks !== []);
        $this->assertSame('kids', $categoryLinks[0][0]);
        $this->assertSame('Детска стая', $categoryLinks[0][1]);
    }

    public function testOrderRejectsWrongSet(): void
    {
        $this->actingAsAdmin();
        $list = $this->get('/api/admin/categories')->assertStatus(200)->json()['data'];
        $active = array_values(array_filter($list, static fn (array $c): bool => empty($c['archived'])));
        $ids = array_map(static fn (array $c): int => (int) $c['id'], $active);
        array_pop($ids);

        $response = $this->postJson('/api/admin/categories/order', ['ids' => $ids]);
        $response->assertStatus(422);
    }

    public function testSlugChangeUpdatesLinks(): void
    {
        $this->actingAsAdmin();
        $bedsId = $this->categoryId('beds');
        $cat = $this->get('/api/admin/categories/' . $bedsId)->assertStatus(200)->json()['data'];

        $this->postJson('/api/admin/categories/' . $bedsId, [
            'name' => $cat['name'],
            'slug' => 'legla',
            'description' => $cat['description'],
            'imageId' => $cat['image']['id'] ?? null,
            'alt' => $cat['alt'] ?? '',
            'productIds' => $cat['productIds'] ?? [],
            'updatedAt' => $cat['updatedAt'],
        ])->assertStatus(200);

        $home = $this->get('/')->assertStatus(200)->body();
        $this->assertStringContains($this->categoryPath('legla'), $home);
        $this->assertStringContains('data-category="legla"', $home);

        $this->get($this->categoryPath('beds'))->assertStatus(404);
        $this->get($this->categoryPath('legla'))->assertStatus(200);
    }

    public function testArchiveKeepsMemberships(): void
    {
        $this->actingAsAdmin();
        $kidsId = $this->categoryId('kids');
        $before = (int) $this->db()->scalar(
            'SELECT COUNT(*) FROM product_categories WHERE category_id = :id',
            ['id' => $kidsId]
        );
        $this->assertTrue($before > 0);

        $this->postJson('/api/admin/categories/' . $kidsId . '/archive', [])->assertStatus(200);

        $after = (int) $this->db()->scalar(
            'SELECT COUNT(*) FROM product_categories WHERE category_id = :id',
            ['id' => $kidsId]
        );
        $this->assertSame($before, $after);

        $nav = $this->get('/')->assertStatus(200)->body();
        $this->assertFalse(
            (bool) preg_match('/data-category="kids"/', $nav),
            'archived category should leave the nav'
        );
        $this->get('/categories')->assertStatus(200);
        $dir = $this->get('/categories')->body();
        $this->assertFalse(str_contains($dir, $this->categoryPath('kids')));
    }

    private function productId(string $slug): int
    {
        $id = $this->db()->scalar('SELECT id FROM products WHERE slug = :s', ['s' => $slug]);
        $this->assertTrue(is_int($id) || (is_string($id) && ctype_digit($id)));
        return (int) $id;
    }

    private function categoryId(string $slug): int
    {
        $id = $this->db()->scalar('SELECT id FROM categories WHERE slug = :s', ['s' => $slug]);
        $this->assertTrue(is_int($id) || (is_string($id) && ctype_digit($id)));
        return (int) $id;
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
