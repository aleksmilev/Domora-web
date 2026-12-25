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

final class SeoTest extends HttpTestCase
{
    private const BASE = 'https://domora.example';

    private string $uploadsDir = '';

    private mixed $previousAppUrl = null;

    private mixed $previousEnv = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->previousAppUrl = config('app_url');
        $this->previousEnv = config('env');
        Config::instance()->set('app_url', self::BASE);
        // Production, so the non-production blanket noindex (Task 2) does not mask page-level robots rules.
        Config::instance()->set('env', 'production');
        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/seo-test-' . bin2hex(random_bytes(4));
        if (!mkdir($this->uploadsDir, 0755, true) && !is_dir($this->uploadsDir)) {
            $this->fail('Cannot create uploads dir: ' . $this->uploadsDir);
        }
        $this->seed();
        $this->clock('2026-12-24T12:00:00+00:00');
    }

    public function tearDown(): void
    {
        Config::instance()->set('app_url', $this->previousAppUrl);
        Config::instance()->set('env', $this->previousEnv);
        if ($this->uploadsDir !== '' && is_dir($this->uploadsDir)) {
            $this->removeTree($this->uploadsDir);
        }
        parent::tearDown();
    }

    public function testCanonicalDropsFilters(): void
    {
        $body = $this->get($this->categoryPath('mattresses') . '?size=160/200&sort=1')->assertStatus(200)->body();
        $this->assertSame(self::BASE . $this->categoryPath('mattresses'), $this->canonicalOf($body));
        $this->assertSame(
            self::BASE . $this->categoryPath('mattresses'),
            $this->canonicalOf($this->get($this->categoryPath('mattresses'))->body())
        );
    }

    public function testPromotionsKeepsGroup(): void
    {
        $body = $this->get('/promotions?group=mattresses&sort=2')->assertStatus(200)->body();
        $this->assertSame(self::BASE . '/promotions?group=mattresses', $this->canonicalOf($body));
        $this->assertSame(
            self::BASE . '/promotions',
            $this->canonicalOf($this->get('/promotions')->body())
        );
    }

    public function testSearchNoindexNoCanonical(): void
    {
        $body = $this->get('/search?q=' . rawurlencode('диван'))->assertStatus(200)->body();
        $this->assertSame(null, $this->canonicalOf($body));
        $this->assertStringContains('<meta name="robots" content="noindex,follow">', $body);
    }

    public function testProductCanonicalIgnoresSize(): void
    {
        $body = $this->get($this->productPath('pocket') . '?size=90/200')->assertStatus(200)->body();
        $this->assertSame(self::BASE . $this->productPath('pocket'), $this->canonicalOf($body));
    }

    public function testProductJsonLd(): void
    {
        $product = $this->ldOfType($this->get($this->productPath('pocket'))->assertStatus(200)->body(), 'Product');
        $this->assertSame('DM-MAT-024', $product['sku']);
        $offers = $product['offers'];
        $this->assertSame('AggregateOffer', $offers['@type']);
        $this->assertSame('EUR', $offers['priceCurrency']);
        $this->assertSame('246.75', $offers['lowPrice']);
        $this->assertSame('501.75', $offers['highPrice']);
        $this->assertSame(6, $offers['offerCount']);
        $this->assertSame('https://schema.org/InStock', $offers['availability']);
        $this->assertSame('https://schema.org/NewCondition', $offers['itemCondition']);
        $this->assertTrue(!array_key_exists('aggregateRating', $product));
        $this->assertTrue(is_array($product['image']) && $product['image'] !== []);
        $this->assertStringContains(self::BASE . '/uploads/', (string) $product['image'][0]);

        $sofa = $this->ldOfType($this->get($this->productPath('corner-sofa'))->assertStatus(200)->body(), 'Product');
        $this->assertSame('Offer', $sofa['offers']['@type']);
        $this->assertSame('679.15', $sofa['offers']['price']);
        $this->assertSame('EUR', $sofa['offers']['priceCurrency']);
        $this->assertSame(self::BASE . $this->productPath('corner-sofa'), $sofa['offers']['url']);
        $this->assertSame('https://schema.org/MadeToOrder', $sofa['offers']['availability']);
    }

    public function testProductBreadcrumbsMatchVisible(): void
    {
        $body = $this->get($this->productPath('pocket'))->assertStatus(200)->body();
        $list = $this->ldOfType($body, 'BreadcrumbList');
        $names = array_map(static fn (array $i): string => $i['name'], $list['itemListElement']);
        $this->assertSame(['Начало', 'Категории', 'Матраци'], array_slice($names, 0, 3));
        $this->assertSame(4, count($names));
        $this->assertSame(1, $list['itemListElement'][0]['position']);
        $this->assertSame(self::BASE . '/', $list['itemListElement'][0]['item']);
        $this->assertSame(self::BASE . $this->categoryPath('mattresses'), $list['itemListElement'][2]['item']);
    }

    public function testListingHasBreadcrumbsButHomeDoesNot(): void
    {
        $list = $this->ldOfType($this->get($this->categoryPath('mattresses'))->body(), 'BreadcrumbList');
        $this->assertSame('Матраци', $list['itemListElement'][2]['name']);
        $this->assertSame(null, $this->ldOfTypeOrNull($this->get('/')->body(), 'BreadcrumbList'));
    }

    public function testJsonLdEscaped(): void
    {
        $this->db()->run(
            'UPDATE products SET name = ? WHERE slug = ?',
            ['Матрак "X" </script>', 'pocket']
        );
        $body = $this->get($this->productPath('pocket'))->assertStatus(200)->body();
        $this->assertStringContains('\u003C/script\u003E', $body);

        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $body, $m);
        $this->assertTrue(count($m[1]) >= 1);
        $found = false;
        foreach ($m[1] as $json) {
            $this->assertStringNotContains('</script', $json);
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            if (($decoded['@type'] ?? '') === 'Product') {
                $this->assertSame('Матрак "X" </script>', $decoded['name']);
                $found = true;
            }
        }
        $this->assertTrue($found, 'Product JSON-LD present');
        // The raw name must not appear unescaped anywhere in the page.
        $this->assertStringNotContains('</script>"', $body);
        $this->assertSame(
            substr_count($body, '<script'),
            substr_count($body, '</script>'),
            'every script tag closes exactly once'
        );
    }

    public function testOgImageAbsolute(): void
    {
        $body = $this->get($this->productPath('pocket'))->assertStatus(200)->body();
        $og = $this->metaProperties($body);
        $this->assertSame('product', $og['og:type']);
        $this->assertSame('bg_BG', $og['og:locale']);
        $this->assertSame(self::BASE . $this->productPath('pocket'), $og['og:url']);
        $this->assertMatches('#^' . preg_quote(self::BASE, '#') . '/uploads/.+\.(webp|jpg)$#', $og['og:image']);
        $this->assertStringContains('Домора', $og['og:site_name']);
        $this->assertStringContains(' – ', $og['og:title']);
        $this->assertSame('summary_large_image', $this->metaName($body, 'twitter:card'));

        $home = $this->metaProperties($this->get('/')->body());
        $this->assertSame('website', $home['og:type']);
        $this->assertMatches('#^' . preg_quote(self::BASE, '#') . '/uploads/#', $home['og:image']);
        $this->assertSame(self::BASE . '/', $home['og:url']);
    }

    public function testHomeHasOrganization(): void
    {
        $org = $this->ldOfType($this->get('/')->assertStatus(200)->body(), 'FurnitureStore');
        $this->assertSame('Домора', $org['name']);
        $this->assertSame(self::BASE . '/', $org['url']);
        $this->assertSame('02 000 00 00', $org['telephone']);
        $this->assertSame('info@domora.example', $org['email']);
        $this->assertSame('PostalAddress', $org['address']['@type']);
        $this->assertSame('бул. „Примерен“ 24', $org['address']['streetAddress']);
        $this->assertSame('София', $org['address']['addressLocality']);
        $this->assertSame('BG', $org['address']['addressCountry']);
        $this->assertStringContains('10:00', $org['description']);
        $this->assertTrue(!array_key_exists('openingHours', $org));

        $stores = $this->get('/stores')->assertStatus(200)->body();
        $this->assertSame('FurnitureStore', $this->ldOfType($stores, 'FurnitureStore')['@type']);
        $this->assertSame(null, $this->ldOfTypeOrNull($this->get('/about')->body(), 'FurnitureStore'));
    }

    public function testNoSeoTagsInAdminTwin(): void
    {
        Config::instance()->set('env', 'test'); // in-memory sessions
        $this->actingAsAdmin();
        $body = $this->get('/admin' . $this->productPath('pocket'))->assertStatus(200)->body();
        $this->assertStringNotContains('rel="canonical"', $body);
        $this->assertStringNotContains('og:title', $body);
        $this->assertStringNotContains('application/ld+json', $body);
    }

    /** @return array<string, mixed> */
    private function ldOfType(string $body, string $type): array
    {
        $found = $this->ldOfTypeOrNull($body, $type);
        if ($found === null) {
            $this->fail("No JSON-LD of type {$type}");
        }
        return $found;
    }

    /** @return ?array<string, mixed> */
    private function ldOfTypeOrNull(string $body, string $type): ?array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $body, $m);
        foreach ($m[1] as $json) {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            if (is_array($decoded) && ($decoded['@type'] ?? null) === $type) {
                return $decoded;
            }
        }
        return null;
    }

    private function canonicalOf(string $body): ?string
    {
        if (!preg_match('#<link rel="canonical" href="([^"]*)">#', $body, $m)) {
            return null;
        }
        return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** @return array<string, string> */
    private function metaProperties(string $body): array
    {
        preg_match_all('#<meta property="([^"]+)" content="([^"]*)">#', $body, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $row) {
            $out[$row[1]] = html_entity_decode($row[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return $out;
    }

    private function metaName(string $body, string $name): ?string
    {
        if (!preg_match('#<meta name="' . preg_quote($name, '#') . '" content="([^"]*)">#', $body, $m)) {
            return null;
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
