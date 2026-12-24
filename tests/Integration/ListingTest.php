<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Models\CatalogRepository;
use App\Services\Listing;
use App\Services\ListingQuery;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\DatabaseTestCase;

final class ListingTest extends DatabaseTestCase
{
    private string $uploadsDir = '';

    public function setUp(): void
    {
        parent::setUp();
        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/listing-test-' . bin2hex(random_bytes(4));
        if (!mkdir($this->uploadsDir, 0755, true) && !is_dir($this->uploadsDir)) {
            $this->fail('Cannot create uploads dir: ' . $this->uploadsDir);
        }
        $this->seedAndReindex();
    }

    public function tearDown(): void
    {
        if ($this->uploadsDir !== '' && is_dir($this->uploadsDir)) {
            $this->removeTree($this->uploadsDir);
        }
        parent::tearDown();
    }

    public function testParity(): void
    {
        $raw = file_get_contents(APP_ROOT . '/tests/fixtures/demo-parity.json');
        if ($raw === false) {
            $this->fail('Missing demo-parity.json');
        }
        /** @var array{listings: list<array{case: string, ids: list<string>, offers: list<array{slug: string, size: ?string, price: int, old: ?int, from: bool}>, facetCounts: array<string, int>}>} $parity */
        $parity = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        $listing = $this->listing('2026-12-24');
        foreach ($parity['listings'] as $case) {
            $query = $this->queryFromCase($case['case']);
            $result = $listing->build($query);

            $ids = [];
            $offers = [];
            foreach ($result->items as $item) {
                $ids[] = (string) $item['product']['slug'];
                $offers[] = [
                    'slug' => (string) $item['product']['slug'],
                    'size' => $item['offer']->size,
                    'price' => $item['offer']->priceCents,
                    'old' => $item['offer']->oldCents,
                    'from' => $item['offer']->from,
                ];
            }
            $this->assertSame($case['ids'], $ids, 'ids for ' . $case['case']);
            $this->assertSame($case['offers'], $offers, 'offers for ' . $case['case']);

            $facetCounts = [];
            foreach ($result->facets as $group) {
                foreach ($group as $facet) {
                    $facetCounts[$facet['id']] = $facet['count'];
                }
            }
            $this->assertSame($case['facetCounts'], $facetCounts, 'facets for ' . $case['case']);
        }
    }

    public function testUnknownCategory(): void
    {
        $result = $this->listing('2026-12-24')->build(
            ListingQuery::fromQuery([], 'category', 'nope')
        );
        $this->assertTrue($result->notFound);
        $this->assertSame('Категорията не е намерена', $result->title);
    }

    public function testOffersTitleForOtherGroup(): void
    {
        $result = $this->listing('2026-12-24')->build(
            ListingQuery::fromQuery(['group' => 'beds'], 'offers', null)
        );
        $this->assertSame('Промоции – Легла', $result->title);
    }

    public function testSizeFilterDropsUnmatched(): void
    {
        $result = $this->listing('2026-12-24')->build(
            ListingQuery::fromQuery(['size' => '160/200'], 'category', 'accessories')
        );
        $slugs = [];
        foreach ($result->items as $item) {
            $slugs[] = (string) $item['product']['slug'];
        }
        $this->assertContains('topper', $slugs);
        $this->assertContains('protector', $slugs);
        $this->assertFalse(in_array('pillow', $slugs, true));
    }

    public function testScheduledDiscountNotInOffers(): void
    {
        $tomorrow = '2027-01-01';
        $today = '2026-12-24';
        $this->db()->run(
            'UPDATE product_variants v
             INNER JOIN products p ON p.id = v.product_id
             SET v.discount_start = :start
             WHERE p.slug = :slug',
            ['start' => $tomorrow, 'slug' => 'pocket']
        );

        $listing = $this->listing($today);
        $offers = $listing->build(ListingQuery::fromQuery([], 'offers', null));
        foreach ($offers->items as $item) {
            $this->assertFalse(
                $item['product']['slug'] === 'pocket',
                'pocket must not appear in offers when discount is scheduled'
            );
        }

        $category = $listing->build(ListingQuery::fromQuery([], 'category', 'mattresses'));
        $pocketOffer = null;
        foreach ($category->items as $item) {
            if ($item['product']['slug'] === 'pocket') {
                $pocketOffer = $item['offer'];
                break;
            }
        }
        $this->assertTrue($pocketOffer !== null);
        $this->assertNull($pocketOffer->oldCents);
        // Cheapest sized variant at regular (scheduled → no discount): 82/190.
        $this->assertSame(32900, $pocketOffer->priceCents);
        $this->assertSame('82/190', $pocketOffer->size);
    }

    private function listing(string $today): Listing
    {
        $snapshot = (new CatalogRepository($this->db()))->activeSnapshot();
        return new Listing($snapshot, $today);
    }

    private function queryFromCase(string $case): ListingQuery
    {
        /** @var array<string, mixed> $params */
        $params = [];
        parse_str($case, $params);
        $q = isset($params['q']) ? trim((string) $params['q']) : '';
        if ($q !== '') {
            return ListingQuery::fromQuery($params, 'search', null);
        }
        $category = isset($params['category']) ? (string) $params['category'] : 'mattresses';
        if ($category === 'offers') {
            return ListingQuery::fromQuery($params, 'offers', null);
        }
        return ListingQuery::fromQuery($params, 'category', $category);
    }

    private function seedAndReindex(): void
    {
        $db = $this->db();
        $clock = new Clock();
        $images = new SeedImages(
            $db,
            $clock,
            $this->uploadsDir,
            APP_ROOT . '/demo/assets/images'
        );
        $seeder = new DemoSeeder(
            $db,
            $clock,
            $images,
            $this->uploadsDir,
            APP_ROOT . '/database/seed/demo-catalog.json',
            APP_ROOT . '/database/seed/demo-extras.php'
        );
        $seeder->run(true);
        (new CatalogRepository($db))->reindexSearchText();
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
