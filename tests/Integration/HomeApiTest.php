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

final class HomeApiTest extends HttpTestCase
{
    private string $uploadsDir = '';

    public function setUp(): void
    {
        parent::setUp();
        Config::instance()->set('env', 'test');

        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/home-api-' . bin2hex(random_bytes(4));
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

    public function testHomeSaveChangesStorefront(): void
    {
        $this->actingAsAdmin();
        $current = $this->get('/api/admin/home')->assertStatus(200)->json()['data'];
        $latexId = $this->productId('latex');

        $sections = array_values(array_filter(
            array_map('strval', $current['sections'] ?? []),
            static fn (string $id): bool => $id !== 'stores'
        ));
        array_unshift($sections, 'stores');

        $this->postJson('/api/admin/home', [
            'sections' => $sections,
            'hidden' => ['guides'],
            'featured' => [$latexId],
            'popular' => $this->idsFromPayload($current['popular'] ?? []),
            'updatedAt' => $current['updatedAt'],
        ])->assertStatus(200);

        $home = $this->get('/')->assertStatus(200)->body();

        if (!preg_match_all('/<main\b[^>]*>(.*?)<\/main>/s', $home, $mainMatch)) {
            $this->fail('main missing');
        }
        $main = $mainMatch[1][0] ?? '';
        $storesPos = strpos($main, 'id="stores"');
        $heroPos = strpos($main, 'section-028');
        $this->assertTrue($storesPos !== false, 'stores section missing');
        $this->assertTrue($heroPos !== false, 'hero section missing');
        $this->assertTrue($storesPos < $heroPos, 'stores should render before hero');

        $this->assertFalse(str_contains($home, 'class="section-068"'), 'guides section should be hidden');

        $this->assertStringContains('Латексов матрак', $home);
        $this->assertStringContains($this->productPath('latex'), $home);
        // Default featured pocket should no longer be the showcase lead when featured=[latex].
        if (preg_match('/id="home-offers"(.*?)<\/div>\s*<\/section>/s', $home, $offers)) {
            $this->assertStringContains($this->productPath('latex'), $offers[1]);
            $this->assertFalse(str_contains($offers[1], $this->productPath('pocket')));
        } else {
            $this->fail('home-offers missing');
        }
    }

    public function testHomeRejectsBadSections(): void
    {
        $this->actingAsAdmin();
        $current = $this->get('/api/admin/home')->assertStatus(200)->json()['data'];
        $sections = array_values(array_filter(
            array_map('strval', $current['sections'] ?? []),
            static fn (string $id): bool => $id !== 'hero'
        ));

        $response = $this->postJson('/api/admin/home', [
            'sections' => $sections,
            'hidden' => [],
            'featured' => [],
            'popular' => [],
            'updatedAt' => $current['updatedAt'],
        ]);
        $response->assertStatus(422);
    }

    /**
     * @param mixed $items
     * @return list<int>
     */
    private function idsFromPayload(mixed $items): array
    {
        if (!is_array($items)) {
            return [];
        }
        $out = [];
        foreach ($items as $item) {
            if (is_array($item) && isset($item['id'])) {
                $out[] = (int) $item['id'];
            } elseif (is_int($item) || (is_string($item) && ctype_digit($item))) {
                $out[] = (int) $item;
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
