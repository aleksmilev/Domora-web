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

final class SitemapTest extends HttpTestCase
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

    public function testSitemapListsActiveOnly(): void
    {
        $res = $this->get('/sitemap.xml')->assertStatus(200);
        $res->assertHeader('Content-Type', 'application/xml; charset=utf-8');
        $urls = $this->locs($res->body());
        $this->assertSame(self::BASE . '/', $urls[0]);
        $this->assertContains(self::BASE . '/categories', $urls);
        $this->assertContains(self::BASE . '/promotions', $urls);
        foreach (['about', 'stores', 'delivery', 'payments', 'installments', 'returns', 'terms', 'privacy'] as $page) {
            $this->assertContains(self::BASE . '/' . $page, $urls);
        }
        $this->assertContains(self::BASE . $this->categoryPath('kids'), $urls);
        $this->assertCount(20, $this->filter($urls, '/product/'));
        $this->assertCount(9, $this->filter($urls, '/category/'));

        $this->db()->run("UPDATE products SET archived_at = '2026-12-01 00:00:00' WHERE slug = 'latex'");
        $this->db()->run("UPDATE categories SET archived_at = '2026-12-01 00:00:00' WHERE slug = 'kids'");
        $urls = $this->locs($this->get('/sitemap.xml')->body());
        $this->assertCount(19, $this->filter($urls, '/product/'));
        $this->assertTrue(!in_array(self::BASE . $this->productPath('latex'), $urls, true));
        $this->assertTrue(!in_array(self::BASE . $this->categoryPath('kids'), $urls, true));
        $this->assertCount(8, $this->filter($urls, '/category/'));
    }

    public function testSitemapLastmod(): void
    {
        $this->db()->run("UPDATE products SET updated_at = '2026-11-05 09:00:00' WHERE slug = 'pocket'");
        $found = null;
        foreach ($this->entries($this->get('/sitemap.xml')->body()) as $entry) {
            if ($entry['loc'] === self::BASE . $this->productPath('pocket')) {
                $found = $entry['lastmod'];
            }
        }
        $this->assertSame('2026-11-05', $found);
    }

    public function testSitemapXmlValid(): void
    {
        $this->db()->run('UPDATE categories SET name = ? WHERE slug = ?', ['Легла & <матраци>', 'beds']);
        $body = $this->get('/sitemap.xml')->body();
        $this->assertTrue(str_starts_with($body, '<?xml version="1.0" encoding="UTF-8"?>'), 'xml declaration');
        $this->assertStringContains('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', $body);
        $this->assertTrue(count($this->entries($body)) > 30, 'entries parsed');
    }

    public function testSitemapEscapesUrls(): void
    {
        Config::instance()->set('app_url', 'https://domora.example/?a=1&b=2');
        $body = $this->get('/sitemap.xml')->body();
        $this->assertStringContains('https://domora.example/?a=1&amp;b=2/', $body);
        $this->assertTrue(count($this->entries($body)) > 30, 'still well formed');
    }

    public function testProductionRobots(): void
    {
        $res = $this->get('/robots.txt')->assertStatus(200);
        $res->assertHeader('Content-Type', 'text/plain; charset=utf-8');
        $this->assertSame(
            "User-agent: *\nDisallow: /admin\nDisallow: /api/\nDisallow: /search\nDisallow: /order\nSitemap: " . self::BASE . "/sitemap.xml\n",
            $res->body()
        );
        $this->assertTrue(!is_file(APP_ROOT . '/public/robots.txt'), 'static robots.txt removed');
    }

    public function testStagingDisallowsAll(): void
    {
        Config::instance()->set('env', 'staging');
        $robots = $this->get('/robots.txt')->assertStatus(200);
        $this->assertSame("User-agent: *\nDisallow: /\n", $robots->body());
        $home = $this->get('/')->assertStatus(200);
        $this->assertStringContains('<meta name="robots" content="noindex,nofollow">', $home->body());
        $home->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/sitemap.xml')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function testProductionPagesAreIndexable(): void
    {
        $res = $this->get('/');
        $this->assertStringNotContains('noindex', $res->body());
        $this->assertTrue($res->header('X-Robots-Tag') === null);
    }

    /** @return list<string> */
    private function locs(string $body): array
    {
        return array_map(static fn (array $e): string => $e['loc'], $this->entries($body));
    }

    /**
     * Parses the sitemap and fails if it is not well formed. Uses simplexml when the
     * extension exists; otherwise checks the exact line format the controller writes
     * (every text node escaped, only the expected tags).
     *
     * @return list<array{loc: string, lastmod: ?string}>
     */
    private function entries(string $body): array
    {
        $out = [];
        if (function_exists('simplexml_load_string')) {
            $xml = simplexml_load_string($body);
            $this->assertTrue($xml !== false, 'sitemap is valid XML');
            foreach ($xml->url as $u) {
                $out[] = ['loc' => (string) $u->loc, 'lastmod' => isset($u->lastmod) ? (string) $u->lastmod : null];
            }
            return $out;
        }

        $text = '(?:[^<>&]|&amp;|&lt;|&gt;|&quot;|&apos;|&#\d+;)+';
        $lines = explode("\n", rtrim($body, "\n"));
        $this->assertSame('<?xml version="1.0" encoding="UTF-8"?>', array_shift($lines));
        $this->assertSame('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', array_shift($lines));
        $this->assertSame('</urlset>', array_pop($lines));
        foreach ($lines as $line) {
            $ok = preg_match('~^  <url><loc>(' . $text . ')</loc>(?:<lastmod>(\d{4}-\d{2}-\d{2})</lastmod>)?</url>$~u', $line, $m);
            $this->assertSame(1, $ok, 'malformed sitemap line: ' . $line);
            $out[] = [
                'loc' => html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8'),
                'lastmod' => ($m[2] ?? '') !== '' ? $m[2] : null,
            ];
        }
        return $out;
    }

    /**
     * @param list<string> $urls
     * @return list<string>
     */
    private function filter(array $urls, string $needle): array
    {
        return array_values(array_filter($urls, static fn (string $u): bool => str_contains($u, $needle)));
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
