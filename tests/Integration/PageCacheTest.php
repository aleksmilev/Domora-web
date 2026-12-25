<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Core\Kernel;
use App\Core\PageCache;
use App\Models\CatalogRepository;
use App\Services\Content;
use App\Services\FilePageCacheInvalidator;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\HttpTestCase;

final class PageCacheTest extends HttpTestCase
{
    private string $uploadsDir = '';

    private string $cacheDir = '';

    public function setUp(): void
    {
        parent::setUp();

        $storage = rtrim((string) config('paths.storage'), '/');
        $this->cacheDir = $storage . '/tmp/cache-test-' . bin2hex(random_bytes(4));
        if (!mkdir($this->cacheDir, 0750, true) && !is_dir($this->cacheDir)) {
            $this->fail('Cannot create cache dir: ' . $this->cacheDir);
        }

        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/page-cache-' . bin2hex(random_bytes(4));
        if (!mkdir($this->uploadsDir, 0755, true) && !is_dir($this->uploadsDir)) {
            $this->fail('Cannot create uploads dir: ' . $this->uploadsDir);
        }

        $this->seed();
        $this->clock('2026-12-24T12:00:00+00:00');
        $this->bindPageCache(2000);
    }

    public function tearDown(): void
    {
        if ($this->cacheDir !== '' && is_dir($this->cacheDir)) {
            $this->removeTree($this->cacheDir);
        }
        if ($this->uploadsDir !== '' && is_dir($this->uploadsDir)) {
            $this->removeTree($this->uploadsDir);
        }
        parent::tearDown();
    }

    public function testSecondRequestIsHit(): void
    {
        $first = $this->get($this->productPath('pocket'))->assertStatus(200);
        $body = $first->body();

        $path = $this->productPath('pocket');
        $this->db()->resetQueryCount();
        $second = $this->get($path)->assertStatus(200);
        $second->assertHeader('X-Cache', 'HIT');
        $this->assertSame($body, $second->body());
        $this->assertSame(0, $this->db()->queryCount(), 'cache hit must not touch the database');
    }

    public function testAdminCookieBypasses(): void
    {
        $this->withCookie('domora_admin', 'x');
        $res = $this->get($this->productPath('pocket'))->assertStatus(200);
        $this->assertNull($this->headerValue($res->response()->headers(), 'X-Cache'));
        $this->assertSame(0, $this->countCacheFiles(), 'admin cookie must not write cache files');
    }

    public function testArrayFilterParamsDoNotPoisonCleanUrl(): void
    {
        $filtered = $this->get('/promotions?stock[]=st1')->assertStatus(200);
        $clean = $this->get('/promotions')->assertStatus(200);
        $this->assertNull(
            $this->headerValue($clean->response()->headers(), 'X-Cache'),
            'a filtered page must not be served for the clean URL'
        );
        $this->assertFalse($filtered->body() === $clean->body());
        $this->get('/promotions?stock[]=st1')->assertHeader('X-Cache', 'HIT');
    }

    public function testNot200NotCached(): void
    {
        $this->get($this->categoryPath('nope'))->assertStatus(404);
        $this->assertSame(0, $this->countCacheFiles());
    }

    public function testEntryExpiresAtSofiaMidnight(): void
    {
        $this->clock('2026-12-24T21:59:00Z');
        $this->bindPageCache(2000);

        $this->get($this->productPath('pocket'))->assertStatus(200);
        $this->assertTrue($this->countCacheFiles() >= 1);

        $this->clock('2026-12-24T22:00:01Z');
        $this->bindPageCache(2000);

        $this->db()->resetQueryCount();
        $res = $this->get($this->productPath('pocket'))->assertStatus(200);
        $this->assertNull($this->headerValue($res->response()->headers(), 'X-Cache'));
        $this->assertTrue($this->db()->queryCount() > 0, 'expired entry must miss and hit the database');
    }

    public function testQueryEntriesCapped(): void
    {
        $this->bindPageCache(3);

        for ($i = 0; $i < 5; $i++) {
            $this->get('/search?q=cap' . $i)->assertStatus(200);
        }
        $this->assertSame(3, $this->countCacheFiles(), 'query URLs must stop at maxFiles');

        $this->get('/about')->assertStatus(200);
        $this->assertSame(4, $this->countCacheFiles(), 'clean URLs must still be cached past the query cap');
    }

    public function testEtag304(): void
    {
        $first = $this->get($this->productPath('pocket'))->assertStatus(200);
        $etag = $this->headerValue($first->response()->headers(), 'ETag');
        $this->assertTrue($etag !== null && $etag !== '', 'fresh cacheable response must send ETag');

        $second = $this->get($this->productPath('pocket'), ['If-None-Match' => $etag])->assertStatus(304);
        $second->assertHeader('X-Cache', 'HIT');
        $this->assertSame('', $second->body());
    }

    public function testPurgeAll(): void
    {
        $this->get($this->productPath('pocket'))->assertStatus(200);
        $this->get($this->productPath('pocket'))->assertHeader('X-Cache', 'HIT');

        /** @var PageCache $cache */
        $cache = Kernel::instance()->container()->get(PageCache::class);
        $cache->purgeAll();

        $this->db()->resetQueryCount();
        $res = $this->get($this->productPath('pocket'))->assertStatus(200);
        $this->assertNull($this->headerValue($res->response()->headers(), 'X-Cache'));
        $this->assertTrue($this->db()->queryCount() > 0);
    }

    private function bindPageCache(int $maxFiles): void
    {
        $dir = $this->cacheDir;
        $container = Kernel::instance()->container();
        $container->set(
            PageCache::class,
            static function ($c) use ($dir, $maxFiles): PageCache {
                return new PageCache(
                    $dir,
                    $c->get(Clock::class),
                    $maxFiles,
                    true,
                );
            }
        );
        $container->set(
            \App\Services\CacheInvalidator::class,
            static function ($c): \App\Services\CacheInvalidator {
                return new FilePageCacheInvalidator($c->get(PageCache::class));
            }
        );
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

    /** @param array<string, string> $headers */
    private function headerValue(array $headers, string $name): ?string
    {
        foreach ($headers as $headerName => $headerValue) {
            if (strcasecmp($headerName, $name) === 0) {
                return $headerValue;
            }
        }
        return null;
    }

    private function countCacheFiles(): int
    {
        if (!is_dir($this->cacheDir)) {
            return 0;
        }
        $count = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->cacheDir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.html')) {
                $count++;
            }
        }
        return $count;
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
