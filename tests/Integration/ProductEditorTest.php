<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Core\Kernel;
use App\Core\Passwords;
use App\Models\AdminUserRepository;
use App\Models\AuditLog;
use App\Models\CatalogRepository;
use App\Models\ImageRepository;
use App\Models\ProductRepository;
use App\Services\CacheInvalidator;
use App\Services\CatalogSearch;
use App\Services\Content;
use App\Services\ProductEditor;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\HttpTestCase;

final class ProductEditorTest extends HttpTestCase
{
    private string $uploadsDir = '';

    private SpyProductCacheInvalidator $purgeSpy;

    private int $adminId = 0;

    public function setUp(): void
    {
        parent::setUp();

        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/product-editor-' . bin2hex(random_bytes(4));
        if (!mkdir($this->uploadsDir, 0755, true) && !is_dir($this->uploadsDir)) {
            $this->fail('Cannot create uploads dir: ' . $this->uploadsDir);
        }

        $this->purgeSpy = new SpyProductCacheInvalidator();
        Kernel::instance()->container()->set(
            CacheInvalidator::class,
            fn (): CacheInvalidator => $this->purgeSpy
        );

        $this->seed();
        $this->clock('2026-12-24T12:00:00+00:00');

        /** @var AdminUserRepository $users */
        $users = Kernel::instance()->container()->get(AdminUserRepository::class);
        $this->adminId = $users->create(
            'editor@example.test',
            'Редактор',
            Passwords::hash('correct-horse-battery')
        );
    }

    public function tearDown(): void
    {
        if ($this->uploadsDir !== '' && is_dir($this->uploadsDir)) {
            $this->removeTree($this->uploadsDir);
        }
        parent::tearDown();
    }

    public function testLoadPocket(): void
    {
        $json = $this->editor()->load($this->pocketId());
        $this->assertSame('pocket', $json['slug']);
        $this->assertSame('DM-MAT-024', $json['code']);
        $this->assertFalse((bool) $json['archived']);
        $this->assertTrue(is_array($json['base'] ?? null));
        $this->assertTrue(is_array($json['variants'] ?? null));
        $this->assertCount(6, $json['variants']);
        $this->assertSame('160/200', $json['variants'][4]['size'] ?? null);
        $this->assertSame(2500, $json['variants'][4]['rule']['value'] ?? null);
        $this->assertTrue((bool) ($json['variants'][4]['rule']['discount'] ?? false));
        $this->assertSame('percent', $json['variants'][4]['rule']['kind'] ?? null);
    }

    public function testBlank(): void
    {
        $mattressesId = $this->categoryId('mattresses');
        $blank = $this->editor()->blank($mattressesId);
        $this->assertNull($blank['id']);
        $this->assertNull($blank['slug']);
        $this->assertSame('', $blank['name']);
        $this->assertSame('', $blank['code']);
        $this->assertSame('2–5 работни дни', $blank['deliveryText']);
        $this->assertSame($mattressesId, $blank['primaryCategoryId']);
        $this->assertSame([$mattressesId], $blank['categoryIds']);
        $this->assertSame(0, $blank['base']['regularCents']);
        $this->assertFalse((bool) $blank['base']['discount']);
        $this->assertSame('percent', $blank['base']['kind']);
        $this->assertSame(0, $blank['base']['value']);
        $this->assertSame('percent', $blank['base']['display']);
        $this->assertSame([], $blank['variants']);
        $this->assertSame([], $blank['specs']);
        $this->assertFalse((bool) $blank['archived']);
    }

    public function testDuplicateDraftNaming(): void
    {
        $pocketId = $this->pocketId();
        $draft = $this->editor()->duplicateDraft($pocketId);
        $this->assertNull($draft['id']);
        $this->assertNull($draft['slug']);
        $this->assertFalse((bool) $draft['archived']);
        $this->assertTrue(str_ends_with((string) $draft['name'], ' (копие)'));
        $this->assertSame('DM-MAT-024-COPY', $draft['code']);

        $saved = $this->editor()->save(null, $draft, $this->adminId);
        $this->assertTrue($saved['id'] > 0);

        $draft2 = $this->editor()->duplicateDraft($pocketId);
        $this->assertSame('DM-MAT-024-COPY-2', $draft2['code']);
    }

    public function testSaveRoundTrip(): void
    {
        $editor = $this->editor();
        $pocketId = $this->pocketId();
        $json = $editor->load($pocketId);
        $json['name'] = 'Покет матрак тест име';

        $result = $editor->save($pocketId, $json, $this->adminId);
        $this->assertSame($pocketId, $result['id']);
        $this->assertSame(1, $this->purgeSpy->calls);

        $reloaded = $editor->load($pocketId);
        $this->assertSame('Покет матрак тест име', $reloaded['name']);

        $listing = $this->get($this->categoryPath('mattresses'))->assertStatus(200)->body();
        $this->assertStringContains('Покет матрак тест име', $listing);

        $searchText = (string) $this->db()->scalar(
            'SELECT search_text FROM products WHERE id = :id',
            ['id' => $pocketId]
        );
        $normalized = CatalogSearch::normalize('Покет матрак тест име');
        $this->assertTrue(
            str_contains($searchText, $normalized),
            'search_text should contain normalised new name'
        );
    }

    public function testVariantIdsStable(): void
    {
        $editor = $this->editor();
        $pocketId = $this->pocketId();
        $json = $editor->load($pocketId);

        $beforeId = (int) $this->db()->scalar(
            'SELECT id FROM product_variants
             WHERE product_id = :pid AND size = :size',
            ['pid' => $pocketId, 'size' => '160/200']
        );
        $this->assertTrue($beforeId > 0);

        foreach ($json['variants'] as $i => $variant) {
            if (($variant['size'] ?? null) === '160/200') {
                $json['variants'][$i]['rule']['regularCents'] = (int) $variant['rule']['regularCents'] + 100;
            }
        }

        $editor->save($pocketId, $json, $this->adminId);

        $afterId = (int) $this->db()->scalar(
            'SELECT id FROM product_variants
             WHERE product_id = :pid AND size = :size',
            ['pid' => $pocketId, 'size' => '160/200']
        );
        $this->assertSame($beforeId, $afterId);
    }

    public function testCreateGetsSlug(): void
    {
        $editor = $this->editor();
        $mattressesId = $this->categoryId('mattresses');
        $blank = $editor->blank($mattressesId);
        $blank['name'] = 'Офис стол';
        $blank['code'] = 'DM-DESK-001';
        $blank['info'] = 'Кратко';
        $blank['description'] = 'Пълно описание';
        $blank['base']['regularCents'] = 19900;

        $first = $editor->save(null, $blank, $this->adminId);
        $this->assertSame('ofis-stol', $first['slug']);

        $blank2 = $editor->blank($mattressesId);
        $blank2['name'] = 'Офис стол';
        $blank2['code'] = 'DM-DESK-002';
        $blank2['info'] = 'Кратко';
        $blank2['description'] = 'Пълно описание';
        $blank2['base']['regularCents'] = 21900;

        $second = $editor->save(null, $blank2, $this->adminId);
        $this->assertSame('ofis-stol-2', $second['slug']);
    }

    private function editor(): ProductEditor
    {
        $db = $this->db();
        /** @var Clock $clock */
        $clock = Kernel::instance()->container()->get(Clock::class);

        return new ProductEditor(
            $db,
            new ProductRepository($db, $clock),
            new CatalogRepository($db),
            new ImageRepository($db, $clock),
            new AuditLog($db, $clock),
            $this->purgeSpy,
            $clock
        );
    }

    private function pocketId(): int
    {
        $id = $this->db()->scalar('SELECT id FROM products WHERE slug = :s', ['s' => 'pocket']);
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
        Kernel::instance()->container()->set(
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

final class SpyProductCacheInvalidator implements CacheInvalidator
{
    public int $calls = 0;

    public function purgeAll(): void
    {
        $this->calls++;
    }
}
