<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Models\CatalogRepository;
use App\Services\Content;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\HttpTestCase;

final class InfoPagesTest extends HttpTestCase
{
    private string $uploadsDir = '';

    /** @var array<string, string> */
    private const PAGES = [
        'about' => 'За нас',
        'stores' => 'Магазини и контакти',
        'delivery' => 'Доставка и монтаж',
        'payments' => 'Начини на плащане',
        'installments' => 'Покупка на изплащане',
        'returns' => 'Връщане и рекламации',
        'terms' => 'Общи условия',
        'privacy' => 'Поверителност и бисквитки',
    ];

    public function setUp(): void
    {
        parent::setUp();
        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/info-test-' . bin2hex(random_bytes(4));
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

    public function testEachInfoPageRenders(): void
    {
        foreach (self::PAGES as $slug => $title) {
            $body = $this->get('/' . $slug)->assertStatus(200)->body();
            if (!preg_match('/<h1 class="heading-103">(.*?)<\/h1>/s', $body, $m)) {
                $this->fail("Missing h1 on /{$slug}");
            }
            $this->assertSame($title, trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        }
    }

    public function testSidebarMarksCurrent(): void
    {
        $body = $this->get('/delivery')->assertStatus(200)->body();
        if (!preg_match(
            '/<aside class="info-sidebar"[^>]*>(.*?)<\/aside>/s',
            $body,
            $aside
        )) {
            $this->fail('info-sidebar missing');
        }
        $this->assertTrue(
            (bool) preg_match(
                '/<a[^>]*href="[^"]*\/delivery"[^>]*aria-current="page"[^>]*>\s*Доставка и монтаж\s*<\/a>|<a[^>]*aria-current="page"[^>]*href="[^"]*\/delivery"[^>]*>\s*Доставка и монтаж\s*<\/a>/u',
                $aside[1]
            ),
            'Delivery sidebar link should have aria-current=page'
        );
    }

    public function testDemoNoteNotRendered(): void
    {
        // about.html has no demo-note; assert the design-note wording from sibling pages is absent.
        $this->get('/about')->assertStatus(200)->assertDontSee('Демонстрационен');
    }

    public function testStoresDetails(): void
    {
        $body = $this->get('/stores')->assertStatus(200)->body();
        $this->assertStringContains('бул. „Примерен“ 24, София', $body);
        $this->assertStringContains('Домора Мебели ЕООД · ЕИК 000000000', $body);
    }

    public function test404HasLayoutAndStatus(): void
    {
        $body = $this->get('/nope')->assertStatus(404)->body();
        $this->assertStringContains('id="storefront-nav"', $body);
        $this->assertStringContains('Страницата не е намерена', $body);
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
