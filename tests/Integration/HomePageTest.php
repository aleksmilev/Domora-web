<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Models\CatalogRepository;
use App\Models\SettingsRepository;
use App\Services\Content;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\HttpTestCase;

final class HomePageTest extends HttpTestCase
{
    private string $uploadsDir = '';

    public function setUp(): void
    {
        parent::setUp();
        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/home-test-' . bin2hex(random_bytes(4));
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

    public function testSectionsInStoredOrder(): void
    {
        $settings = new SettingsRepository($this->db(), new Clock());
        $settings->set('home.sections', [
            'stores', 'hero', 'services', 'categories', 'offers', 'guides', 'popular',
        ]);
        $body = $this->get('/')->assertStatus(200)->body();
        $storesPos = strpos($body, 'id="stores"');
        $heroPos = strpos($body, 'section-028');
        $this->assertTrue($storesPos !== false && $heroPos !== false, 'sections missing');
        $this->assertTrue($storesPos < $heroPos, '#stores should appear before section-028');
    }

    public function testHiddenSectionNotRendered(): void
    {
        $settings = new SettingsRepository($this->db(), new Clock());
        $settings->set('home.hidden', ['guides']);
        $body = $this->get('/')->assertStatus(200)->body();
        $this->assertStringNotContains('section-068', $body);
    }

    public function testFeaturedPocketUsesDefaultSize(): void
    {
        $body = $this->get('/')->assertStatus(200)->body();
        if (!preg_match('/id="home-offers"(.*?)<\/div>\s*<\/section>/s', $body, $m)) {
            $this->fail('#home-offers not found');
        }
        $offers = $m[1];
        $this->assertStringContains($this->productPath('pocket') . '?size=160/200', $offers);
        $this->assertStringContains('449,25', $offers);
    }

    public function testArchivedFeaturedSkipped(): void
    {
        $this->db()->run(
            'UPDATE products SET archived_at = :at WHERE slug = :slug',
            ['at' => (new Clock())->nowDb(), 'slug' => 'storage-bed']
        );
        $body = $this->get('/')->assertStatus(200)->body();
        if (!preg_match('/id="home-offers"(.*?)<\/div>\s*<\/section>/s', $body, $m)) {
            $this->fail('#home-offers not found');
        }
        $this->assertStringNotContains('storage-bed', $m[1]);
    }

    public function testPhonePlaceholder(): void
    {
        $this->db()->insert(
            'INSERT INTO content_blocks (`key`, value, updated_at, updated_by) VALUES (:k, :v, :at, NULL)',
            ['k' => 'shared.phone', 'v' => '088 111 2222', 'at' => (new Clock())->nowDb()]
        );
        $this->rebindContent();
        $body = $this->get('/')->assertStatus(200)->body();
        $this->assertStringContains('088 111 2222', $body);
    }

    public function testPromoDate(): void
    {
        $this->get('/')->assertStatus(200)->assertSee('до 31.01.2027');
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
        $this->rebindContent();
    }

    private function rebindContent(): void
    {
        $db = $this->db();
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
