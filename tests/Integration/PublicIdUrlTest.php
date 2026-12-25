<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\CatalogRepository;
use App\Services\Content;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Services\Slugger;
use App\Testing\HttpTestCase;

final class PublicIdUrlTest extends HttpTestCase
{
    private string $uploadsDir = '';

    public function setUp(): void
    {
        parent::setUp();
        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/public-id-' . bin2hex(random_bytes(4));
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

    public function testEveryRowHasUniqueNineDigitPublicId(): void
    {
        foreach (['products', 'categories'] as $table) {
            $ids = $this->db()->column('SELECT public_id FROM ' . $table);
            $this->assertTrue($ids !== []);
            $this->assertSame(count($ids), count(array_unique($ids)));
            foreach ($ids as $id) {
                $this->assertTrue((int) $id >= 100000000 && (int) $id <= 999999999);
            }
        }
    }

    public function testProductSlugRedirectsToPublicIdKeepingQuery(): void
    {
        $this->get('/product/pocket?size=160/200')
            ->assertStatus(301)
            ->assertHeader('Location', $this->productPath('pocket') . '?size=160/200');
    }

    public function testCategorySlugRedirectsToPublicIdKeepingQuery(): void
    {
        $this->get('/category/mattresses?sort=1&page=2')
            ->assertStatus(301)
            ->assertHeader('Location', $this->categoryPath('mattresses') . '?sort=1&page=2');
    }

    public function testPublicIdUrlsRender(): void
    {
        $this->get($this->productPath('pocket'))->assertStatus(200);
        $this->get($this->categoryPath('mattresses'))->assertStatus(200);
    }

    public function testUnknownIdAndSlugAre404(): void
    {
        $this->get('/product/123456789')->assertStatus(404);
        $this->get('/category/123456789')->assertStatus(404);
        $this->get('/product/no-such-product')->assertStatus(404);
        $this->get('/category/no-such-category')->assertStatus(404);
    }

    public function testLegacyHtmlGoesStraightToPublicId(): void
    {
        $this->get('/product.html?product=pocket&size=160/200')
            ->assertStatus(301)
            ->assertHeader('Location', $this->productPath('pocket') . '?size=160/200');
        $this->get('/category.html?category=mattresses&sort=1')
            ->assertStatus(301)
            ->assertHeader('Location', $this->categoryPath('mattresses') . '?sort=1');
        $this->get('/product.html')
            ->assertStatus(301)
            ->assertHeader('Location', $this->productPath('pocket'));
    }

    public function testNineDigitSlugsAreRejected(): void
    {
        $threw = false;
        try {
            Validator::slug('123456789', 'URL', 80);
        } catch (ValidationException) {
            $threw = true;
        }
        $this->assertTrue($threw);
        $this->assertSame('item-123456789', Slugger::unique('123456789', static fn (string $s): bool => false, 80));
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
