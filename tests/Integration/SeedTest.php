<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\DatabaseTestCase;

final class SeedTest extends DatabaseTestCase
{
    private string $uploadsDir = '';

    public function setUp(): void
    {
        parent::setUp();
        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/seed-test-' . bin2hex(random_bytes(4));
        if (!mkdir($this->uploadsDir, 0755, true) && !is_dir($this->uploadsDir)) {
            $this->fail('Cannot create uploads dir: ' . $this->uploadsDir);
        }
    }

    public function tearDown(): void
    {
        if ($this->uploadsDir !== '' && is_dir($this->uploadsDir)) {
            $this->removeTree($this->uploadsDir);
        }
        parent::tearDown();
    }

    public function testCounts(): void
    {
        $counts = $this->seeder()->run(true);
        $this->assertSame(9, $counts['categories']);
        $this->assertSame(20, $counts['products']);
        $this->assertSame(86, $counts['variants']);
        $this->assertSame(21, $counts['images']);

        $this->assertSame(9, (int) $this->db()->scalar('SELECT COUNT(*) FROM categories'));
        $this->assertSame(20, (int) $this->db()->scalar('SELECT COUNT(*) FROM products'));
        $this->assertSame(86, (int) $this->db()->scalar('SELECT COUNT(*) FROM product_variants'));
        $this->assertSame(21, (int) $this->db()->scalar('SELECT COUNT(*) FROM images'));
    }

    public function testMadeToOrder(): void
    {
        $this->seeder()->run(true);
        $slugs = $this->db()->column('SELECT slug FROM products WHERE made_to_order = 1 ORDER BY slug');
        $this->assertSame(['bedroom-set', 'corner-sofa', 'kids-room', 'modern-kitchen'], $slugs);
    }

    public function testOnSale(): void
    {
        $this->seeder()->run(true);
        $slugs = $this->db()->column(
            'SELECT DISTINCT p.slug
             FROM products p
             INNER JOIN product_variants v ON v.product_id = p.id
             WHERE v.discount_kind IS NOT NULL
             ORDER BY p.slug'
        );
        $this->assertSame(
            ['cool-memory', 'corner-sofa', 'pillow', 'pocket', 'sliding-wardrobe', 'storage-bed'],
            $slugs
        );
    }

    public function testHomeSettings(): void
    {
        $this->seeder()->run(true);
        $raw = $this->db()->scalar('SELECT value FROM settings WHERE `key` = \'home.featured\'');
        $this->assertTrue(is_string($raw));
        /** @var list<int> $ids */
        $ids = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        $expected = [];
        foreach (['pocket', 'storage-bed', 'corner-sofa', 'sliding-wardrobe'] as $slug) {
            $expected[] = (int) $this->db()->scalar(
                'SELECT id FROM products WHERE slug = :s',
                ['s' => $slug]
            );
        }
        $this->assertSame($expected, $ids);
    }

    public function testFreshTwiceIsStable(): void
    {
        $seeder = $this->seeder();
        $first = $seeder->run(true);
        $second = $seeder->run(true);
        $this->assertSame($first, $second);

        $files = $this->listImageFiles($this->uploadsDir);
        $this->assertCount(42, $files); // 21 images × large + card
        foreach ($files as $file) {
            $this->assertMatches('#/[0-9a-f]{2}/[0-9a-f]{32}(-480)?\.(webp|jpg)$#', $file);
        }

        $mime = (string) $this->db()->scalar('SELECT mime FROM images LIMIT 1');
        if (function_exists('imagewebp') && !empty(gd_info()['WebP Support'])) {
            $this->assertSame('image/webp', $mime);
        }
    }

    /** @return list<string> */
    private function listImageFiles(string $dir): array
    {
        $out = [];
        if (!is_dir($dir)) {
            return $out;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getFilename() === '.htaccess') {
                continue;
            }
            $out[] = $file->getPathname();
        }
        return $out;
    }

    private function seeder(): DemoSeeder
    {
        $db = $this->db();
        $clock = new Clock();
        $images = new SeedImages(
            $db,
            $clock,
            $this->uploadsDir,
            APP_ROOT . '/demo/assets/images'
        );
        return new DemoSeeder(
            $db,
            $clock,
            $images,
            $this->uploadsDir,
            APP_ROOT . '/database/seed/demo-catalog.json',
            APP_ROOT . '/database/seed/demo-extras.php'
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
