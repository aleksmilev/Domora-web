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

final class PaginationAndAdminBarTest extends HttpTestCase
{
    private string $uploadsDir = '';

    public function setUp(): void
    {
        parent::setUp();
        Config::instance()->set('env', 'test');
        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/pagination-' . bin2hex(random_bytes(4));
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

    private function cards(string $body): int
    {
        return substr_count($body, 'catalogue-card"');
    }

    public function testCategoryIsPaginated(): void
    {
        Config::instance()->set('catalog.page_size', 4);

        $first = $this->get($this->categoryPath('mattresses'))->assertStatus(200)->body();
        $this->assertSame(4, $this->cards($first));
        $this->assertStringContains('9 продукта', $first);
        $this->assertStringContains('class="pagination"', $first);
        $this->assertStringContains('rel="next"', $first);
        $this->assertStringContains($this->categoryPath('mattresses') . '?page=3', $first);

        $last = $this->get($this->categoryPath('mattresses') . '?page=3')->assertStatus(200)->body();
        $this->assertSame(1, $this->cards($last));
        $this->assertStringContains('rel="prev"', $last);
        $this->assertStringNotContains('rel="next"', $last);

        // Out-of-range and junk pages fall back to valid ones.
        $this->assertSame(1, $this->cards($this->get($this->categoryPath('mattresses') . '?page=99')->body()));
        $this->assertSame(4, $this->cards($this->get($this->categoryPath('mattresses') . '?page=abc')->body()));
    }

    public function testPagerKeepsSortAndSinglePageHasNoPager(): void
    {
        Config::instance()->set('catalog.page_size', 4);
        $body = $this->get($this->categoryPath('mattresses') . '?sort=1')->assertStatus(200)->body();
        $this->assertStringContains($this->categoryPath('mattresses') . '?sort=1&amp;page=2', $body);

        Config::instance()->set('catalog.page_size', 50);
        $this->assertStringNotContains('class="pagination"', $this->get($this->categoryPath('mattresses'))->body());
    }

    public function testGuestSeesNoAdminBar(): void
    {
        $this->assertStringNotContains('viewer-bar', $this->get('/')->assertStatus(200)->body());
    }

    public function testAdminSeesBarOnPublicPages(): void
    {
        $this->actingAsAdmin();
        foreach (['/', '/categories', $this->categoryPath('mattresses'), '/delivery'] as $path) {
            $body = $this->get($path)->assertStatus(200)->body();
            $this->assertStringContains('class="viewer-bar"', $body);
            $this->assertStringContains('Админ панел – потребителски изглед', $body);
            $this->assertStringContains('action="/admin/logout"', $body);
            $this->assertStringNotContains('admin-toolbar', $body);
        }
        $this->assertStringContains(
            'href="' . '/admin' . $this->categoryPath('mattresses') . '"',
            $this->get($this->categoryPath('mattresses'))->body()
        );
    }

    public function testInfoSidebarHasNoStoresLink(): void
    {
        $body = $this->get('/payments')->assertStatus(200)->body();
        preg_match('/<aside class="info-sidebar".*?<\/aside>/s', $body, $m);
        $aside = $m[0] ?? '';
        $this->assertStringNotContains('/stores', $aside);
        $positions = [];
        foreach (['/about', '/delivery', '/payments', '/installments', '/returns', '/terms', '/privacy'] as $href) {
            $pos = strpos($aside, 'href="' . $href . '"');
            $this->assertTrue($pos !== false, $href . ' missing from sidebar');
            $positions[] = $pos;
        }
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions);
        // The footer keeps its own order and still links to the stores page.
        $this->assertStringContains('href="/stores"', $body);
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
