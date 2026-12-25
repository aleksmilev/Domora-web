<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Models\CatalogRepository;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\HttpTestCase;

final class LayoutTest extends HttpTestCase
{
    private string $uploadsDir = '';

    public function setUp(): void
    {
        parent::setUp();
        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/layout-test-' . bin2hex(random_bytes(4));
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

    public function testNavShowsFirstSixActiveCategories(): void
    {
        $body = $this->get('/')->assertStatus(200)->body();
        $nav = $this->navHtml($body);
        $this->assertStringContains('Матраци', $nav);
        $this->assertStringContains('Маси и столове', $nav);
        $this->assertStringNotContains('Детска стая', $nav);

        $this->db()->run(
            'UPDATE categories SET archived_at = :at WHERE slug = :slug',
            ['at' => (new Clock())->nowDb(), 'slug' => 'beds']
        );

        $body2 = $this->get('/')->assertStatus(200)->body();
        $nav2 = $this->navHtml($body2);
        $this->assertStringContains('Детска стая', $nav2);
    }

    public function testFooterCopyrightUsesCompany(): void
    {
        $this->get('/')->assertStatus(200)->assertSee('Домора Мебели ЕООД. Всички права запазени.');
    }

    public function testUserTextIsEscaped(): void
    {
        $this->db()->run(
            'UPDATE products SET name = :name WHERE slug = :slug',
            ['name' => '<script>alert(1)</script>', 'slug' => 'pocket']
        );
        $body = $this->get($this->categoryPath('mattresses'))->assertStatus(200)->body();
        $this->assertStringContains('&lt;script&gt;', $body);
        $this->assertStringNotContains('<script>alert', $body);
    }

    public function testNoInlineScriptOrStyle(): void
    {
        foreach (['/', '/categories', $this->categoryPath('mattresses'), $this->productPath('pocket'), '/about'] as $path) {
            $body = $this->get($path)->assertStatus(200)->body();
            if (preg_match_all('/<script\b([^>]*)>/i', $body, $matches)) {
                foreach ($matches[1] as $attrs) {
                    $hasSrc = preg_match('/\bsrc\s*=/i', $attrs) === 1;
                    $isJson = preg_match('/\btype\s*=\s*["\']application\/(ld\+)?json["\']/i', $attrs) === 1;
                    $this->assertTrue(
                        $hasSrc || $isJson,
                        "Inline script on {$path}: <script{$attrs}>"
                    );
                }
            }
            $this->assertStringNotContains(' style="', $body, "Inline style on {$path}");
        }
    }

    private function navHtml(string $body): string
    {
        if (!preg_match('/<nav[^>]*id="storefront-nav"[^>]*>(.*?)<\/nav>/s', $body, $m)) {
            $this->fail('storefront-nav not found');
        }
        return $m[1];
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
