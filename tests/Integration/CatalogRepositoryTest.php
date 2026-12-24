<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Models\CatalogRepository;
use App\Services\CatalogSearch;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\DatabaseTestCase;

final class CatalogRepositoryTest extends DatabaseTestCase
{
    private string $uploadsDir = '';

    public function setUp(): void
    {
        parent::setUp();
        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/catalog-test-' . bin2hex(random_bytes(4));
        if (!mkdir($this->uploadsDir, 0755, true) && !is_dir($this->uploadsDir)) {
            $this->fail('Cannot create uploads dir: ' . $this->uploadsDir);
        }
    }

    public function tearDown(): void
    {
        if ($this->uploadsDir !== '' && is_dir($this->uploadsDir)) {
            $this->removeTree($this->uploadsDir);
        }
        parent::tearDown();
    }

    public function testFourQueries(): void
    {
        $this->seedAndReindex();
        $db = $this->db();
        $db->resetQueryCount();
        $repo = new CatalogRepository($db);
        $snapshot = $repo->activeSnapshot();
        $this->assertSame(4, $db->queryCount());

        $products = $snapshot->products();
        $this->assertCount(20, $products);

        $pocket = $snapshot->productBySlug('pocket');
        $this->assertTrue($pocket !== null);
        $this->assertCount(7, $pocket['variants']);
        $this->assertCount(6, $snapshot->displayVariants($pocket));
    }

    public function testArchivedExcluded(): void
    {
        $this->seedAndReindex();
        $clock = new Clock();
        $now = $clock->nowDb();

        $this->db()->run(
            'UPDATE products SET archived_at = :t WHERE slug = :s',
            ['t' => $now, 's' => 'latex']
        );
        $this->db()->run(
            'UPDATE categories SET archived_at = :t WHERE slug = :s',
            ['t' => $now, 's' => 'kids']
        );

        $snapshot = (new CatalogRepository($this->db()))->activeSnapshot();
        $this->assertTrue($snapshot->productBySlug('latex') === null);
        $this->assertTrue($snapshot->categoryBySlug('kids') === null);
        $this->assertTrue($snapshot->productBySlug('kids-room') !== null);
    }

    public function testSearchParity(): void
    {
        $this->seedAndReindex();
        $snapshot = (new CatalogRepository($this->db()))->activeSnapshot();
        $products = $snapshot->products();
        $allSizes = $snapshot->allSizes();

        $raw = file_get_contents(APP_ROOT . '/tests/fixtures/demo-parity.json');
        if ($raw === false) {
            $this->fail('Missing demo-parity.json');
        }
        /** @var array{searches: list<array{q: string, ids: list<string>, approx: bool, sizeQuery: list<string>}>} $parity */
        $parity = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        foreach ($parity['searches'] as $case) {
            $result = CatalogSearch::search($products, $case['q']);
            $slugs = [];
            foreach ($result['items'] as $item) {
                $slugs[] = (string) $item['slug'];
            }
            $this->assertSame(
                $case['ids'],
                $slugs,
                'search ids for q=' . var_export($case['q'], true)
            );
            $this->assertSame(
                $case['approx'],
                $result['approx'],
                'approx for q=' . var_export($case['q'], true)
            );
            $this->assertSame(
                $case['sizeQuery'],
                CatalogSearch::sizeQuery($case['q'], $allSizes),
                'sizeQuery for q=' . var_export($case['q'], true)
            );
        }
    }

    private function seedAndReindex(): void
    {
        $this->seeder()->run(true);
        (new CatalogRepository($this->db()))->reindexSearchText();
    }

    private function seeder(): DemoSeeder
    {
        $db = $this->db();
        $clock = new Clock();
        $images = new SeedImages(
            $db,
            $clock,
            $this->uploadsDir,
            APP_ROOT . '/demo/assets/images'
        );
        return new DemoSeeder(
            $db,
            $clock,
            $images,
            $this->uploadsDir,
            APP_ROOT . '/database/seed/demo-catalog.json',
            APP_ROOT . '/database/seed/demo-extras.php'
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
