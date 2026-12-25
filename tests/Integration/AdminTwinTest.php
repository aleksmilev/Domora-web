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

final class AdminTwinTest extends HttpTestCase
{
    private string $uploadsDir = '';

    public function setUp(): void
    {
        parent::setUp();
        Config::instance()->set('env', 'test');

        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/admin-twin-' . bin2hex(random_bytes(4));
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

    public function testGuestGetsPortal(): void
    {
        $this->get('/admin' . $this->productPath('pocket'))
            ->assertRedirect('/admin/portal?next=' . rawurlencode('/admin' . $this->productPath('pocket')));
    }

    public function testTwinRendersWithToolbar(): void
    {
        $this->actingAsAdmin();
        $response = $this->get('/admin' . $this->productPath('pocket'));
        $response->assertStatus(200);
        $body = $response->body();
        $this->assertStringContains('admin-toolbar', $body);
        $this->assertStringContains('>Парола</a>', $body);
        $this->assertStringNotContains('>Профил</a>', $body);
        $this->assertStringContains('<a href="' . $this->productPath('pocket') . '">Потребителски изглед</a>', $body);
        $this->assertStringContains('data-template="product"', $body);
        $this->assertStringContains('name="csrf-token"', $body);
        $this->assertStringContains('Админ · ', $body);
        $this->assertStringNotContains('js/cart.js', $body);
    }

    public function testLinksArePrefixed(): void
    {
        $this->actingAsAdmin();
        $body = $this->get('/admin')->body();
        $this->assertStringContains('href="' . '/admin' . $this->categoryPath('mattresses') . '"', $body);
        $this->assertStringContains('href="/admin/categories"', $body);
        $this->assertStringContains('href="/admin/promotions"', $body);
    }

    public function testEditAttributesOnlyInEditMode(): void
    {
        $public = $this->get('/')->body();
        $this->assertStringNotContains('data-edit-group', $public);

        $this->actingAsAdmin();
        $admin = $this->get('/admin')->body();
        $this->assertStringContains('data-edit-group="home.hero"', $admin);
    }

    public function testOrderNotTwinned(): void
    {
        $this->actingAsAdmin();
        $this->get('/admin/order')->assertStatus(404);
    }

    public function testTwinNoStore(): void
    {
        $this->actingAsAdmin();
        $this->get('/admin')->assertHeader('Cache-Control', 'no-store');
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
