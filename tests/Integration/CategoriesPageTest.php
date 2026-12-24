<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Models\CatalogRepository;
use App\Services\Content;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\HttpTestCase;

final class CategoriesPageTest extends HttpTestCase
{
    private string $uploadsDir = '';

    public function setUp(): void
    {
        parent::setUp();
        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/cats-test-' . bin2hex(random_bytes(4));
        if (!mkdir($this->uploadsDir, 0755, true) && !is_dir($this->uploadsDir)) {
            $this->fail('Cannot create uploads dir: ' . $this->uploadsDir);
        }
        $this->seed();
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
        $body = $this->get('/categories')->assertStatus(200)->body();
        $this->assertDirectoryCount($body, 'Матраци', '9 продукта');
        $this->assertDirectoryCount($body, 'Легла', '1 продукт');
        $this->assertDirectoryCount($body, 'Аксесоари', '4 продукта');
    }

    public function testCategoryWithoutImage(): void
    {
        $this->db()->run(
            'UPDATE categories SET image_id = NULL WHERE slug = :slug',
            ['slug' => 'kids']
        );
        $body = $this->get('/categories')->assertStatus(200)->body();
        $this->assertStringContains('/assets/img/placeholder.svg', $body);
    }

    private function assertDirectoryCount(string $body, string $name, string $count): void
    {
        if (!preg_match(
            '/directory-card[^>]*>.*?directory-label.*?<span>' . preg_quote($name, '/') . '<\/span>.*?<small>(.*?)<\/small>/s',
            $body,
            $m
        )) {
            $this->fail("Directory card for {$name} not found");
        }
        $this->assertSame($count, trim($m[1]), "Count for {$name}");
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
