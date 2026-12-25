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

final class PromotionApiTest extends HttpTestCase
{
    private string $uploadsDir = '';

    public function setUp(): void
    {
        parent::setUp();
        Config::instance()->set('env', 'test');

        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/promo-api-' . bin2hex(random_bytes(4));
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

    public function testPromotionsFilter(): void
    {
        $this->actingAsAdmin();

        $active = $this->get('/api/admin/promotions?status=active')
            ->assertStatus(200)
            ->json()['data'];
        $this->assertTrue(is_array($active));
        $activeSlugs = $this->productSlugs($active);
        sort($activeSlugs);
        $this->assertSame(
            ['cool-memory', 'corner-sofa', 'pillow', 'pocket', 'sliding-wardrobe', 'storage-bed'],
            $activeSlugs
        );

        $none = $this->get('/api/admin/promotions?status=none')
            ->assertStatus(200)
            ->json()['data'];
        $this->assertTrue(is_array($none));
        $noneSlugs = $this->productSlugs($none);
        $this->assertTrue(in_array('bonnell', $noneSlugs, true), 'bonnell should appear under none');

        $pocketId = $this->productId('pocket');
        $this->db()->run(
            'UPDATE product_variants
             SET discount_start = :start
             WHERE product_id = :p AND size = :size',
            [
                'start' => '2026-12-25',
                'p' => $pocketId,
                'size' => '160/200',
            ]
        );

        $scheduled = $this->get('/api/admin/promotions?status=scheduled')
            ->assertStatus(200)
            ->json()['data'];
        $this->assertTrue(is_array($scheduled));
        $pocketRows = array_values(array_filter(
            $scheduled,
            static function (array $row) use ($pocketId): bool {
                return (int) ($row['product']['id'] ?? 0) === $pocketId;
            }
        ));
        $this->assertCount(1, $pocketRows);
        $rules = $pocketRows[0]['rules'] ?? [];
        $this->assertTrue(is_array($rules));
        $this->assertCount(1, $rules);
        $this->assertSame('160/200', $rules[0]['size'] ?? null);
        $this->assertSame('scheduled', $rules[0]['status'] ?? null);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<string>
     */
    private function productSlugs(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $url = (string) ($row['product']['url'] ?? '');
            if (preg_match('~/product/(\d{9})~', $url, $m)) {
                $slug = $this->db()->scalar('SELECT slug FROM products WHERE public_id = :p', ['p' => (int) $m[1]]);
                if (is_string($slug)) {
                    $out[] = $slug;
                    continue;
                }
            }
            $id = (int) ($row['product']['id'] ?? 0);
            if ($id > 0) {
                $slug = $this->db()->scalar('SELECT slug FROM products WHERE id = :id', ['id' => $id]);
                if (is_string($slug)) {
                    $out[] = $slug;
                }
            }
        }
        return $out;
    }

    private function productId(string $slug): int
    {
        $id = $this->db()->scalar('SELECT id FROM products WHERE slug = :s', ['s' => $slug]);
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
