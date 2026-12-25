<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Models\CatalogRepository;
use App\Services\Content;
use App\Services\ListingResult;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\HttpTestCase;

final class ListingPageTest extends HttpTestCase
{
    private string $uploadsDir = '';

    public function setUp(): void
    {
        parent::setUp();
        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/listing-page-' . bin2hex(random_bytes(4));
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

    public function testMattressesListing(): void
    {
        $body = $this->get($this->categoryPath('mattresses'))->assertStatus(200)->body();
        $this->assertStringContains('9 продукта', $body);
        if (!preg_match('/id="catalog-grid"(.*?)<\/div>\s*(?:<div class="catalog-empty"|<\/section>)/s', $body, $m)) {
            $this->fail('catalog-grid missing');
        }
        $grid = $m[1];
        if (!preg_match('/<article class="card-057 catalogue-card">(.*?)<\/article>/s', $grid, $card)) {
            $this->fail('first card missing');
        }
        $first = $card[1];
        $this->assertStringContains($this->productPath('pocket'), $first);
        $this->assertStringContains('price-prefix', $first);
        $this->assertStringContains('>от</', $first);
        $this->assertStringContains('246,75', $first);
    }

    public function testFilterFormWorksWithoutJs(): void
    {
        $arrayBody = $this->get($this->categoryPath('mattresses') . '?size[]=160/200&type[]=ty0')->assertStatus(200)->body();
        $commaBody = $this->get($this->categoryPath('mattresses') . '?size=160/200&type=ty0')->assertStatus(200)->body();
        $this->assertSame(
            $this->gridProductHrefs($arrayBody),
            $this->gridProductHrefs($commaBody)
        );
    }

    public function testCheckboxStateAndCounts(): void
    {
        $body = $this->get($this->categoryPath('mattresses') . '?type=ty0')->assertStatus(200)->body();
        $this->assertTrue(
            (bool) preg_match('/id="ty0"[^>]*\bchecked\b|id="ty0"[^>]*checked=/', $body),
            '#ty0 should be checked'
        );

        $raw = file_get_contents(APP_ROOT . '/tests/fixtures/demo-parity.json');
        if ($raw === false) {
            $this->fail('Missing demo-parity.json');
        }
        /** @var array{listings: list<array{case: string, facetCounts: array<string, int>}>} $parity */
        $parity = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $facetCounts = null;
        foreach ($parity['listings'] as $case) {
            if ($case['case'] === 'category=mattresses&type=ty0,ty2&sort=1') {
                $facetCounts = $case['facetCounts'];
                break;
            }
        }
        if ($facetCounts === null) {
            $this->fail('parity case missing');
        }

        $body2 = $this->get($this->categoryPath('mattresses') . '?type=ty0,ty2&sort=1')->assertStatus(200)->body();
        foreach ($facetCounts as $id => $count) {
            if (!preg_match(
                '/id="facet-count-' . preg_quote((string) $id, '/') . '"[^>]*>(.*?)<\/span>/s',
                $body2,
                $m
            )) {
                $this->fail("facet-count-{$id} missing");
            }
            $this->assertSame((string) $count, trim($m[1]), "facet {$id}");
        }
    }

    public function testUnknownCategoryIs404(): void
    {
        $this->get($this->categoryPath('nope'))
            ->assertStatus(404)
            ->assertSee('Категорията не е намерена');
    }

    public function testSearchEmptyRedirects(): void
    {
        $this->get('/search?q=%20')->assertRedirect('/categories');
    }

    public function testSearchTitle(): void
    {
        $body = $this->get('/search?q=' . rawurlencode('диван'))->assertStatus(200)->body();
        $this->assertStringContains('Резултати за „диван“', $body);
        $this->assertStringContains($this->productPath('corner-sofa'), $body);
    }

    public function testPriceErrorShown(): void
    {
        $body = $this->get($this->categoryPath('mattresses') . '?min=50&max=10')->assertStatus(200)->body();
        $this->assertStringContains(ListingResult::PRICE_ERROR_TEXT, $body);
        $this->assertStringContains('9 продукта', $body);
    }

    public function testFilteredIsNoindex(): void
    {
        // Outside production every page is noindex,nofollow (stage 12), which would mask this rule.
        $previousEnv = config('env');
        \App\Core\Config::instance()->set('env', 'production');
        $filtered = $this->get($this->categoryPath('mattresses') . '?size=160/200')->assertStatus(200)->body();
        $this->assertStringContains('noindex,follow', $filtered);
        $clean = $this->get($this->categoryPath('mattresses'))->assertStatus(200)->body();
        $this->assertStringNotContains('noindex,follow', $clean);
        \App\Core\Config::instance()->set('env', $previousEnv);
    }

    /** @return list<string> */
    private function gridProductHrefs(string $body): array
    {
        if (!preg_match('/id="catalog-grid"(.*?)(?:<div class="catalog-empty"|<\/section>)/s', $body, $m)) {
            $this->fail('catalog-grid missing');
        }
        preg_match_all('/href="(\/product\/[^"]+)"/', $m[1], $hrefs);
        return $hrefs[1];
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
