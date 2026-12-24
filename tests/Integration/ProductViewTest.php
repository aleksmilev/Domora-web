<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Models\CatalogRepository;
use App\Services\CatalogSnapshot;
use App\Services\ProductView;
use App\Services\RelatedProducts;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\DatabaseTestCase;

final class ProductViewTest extends DatabaseTestCase
{
    private string $uploadsDir = '';
    private CatalogRepository $repo;
    private CatalogSnapshot $snapshot;

    public function setUp(): void
    {
        parent::setUp();
        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/product-view-test-' . bin2hex(random_bytes(4));
        if (!mkdir($this->uploadsDir, 0755, true) && !is_dir($this->uploadsDir)) {
            $this->fail('Cannot create uploads dir: ' . $this->uploadsDir);
        }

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
        $this->repo = new CatalogRepository($db);
        $this->repo->reindexSearchText();
        $this->snapshot = $this->repo->activeSnapshot();
    }

    public function tearDown(): void
    {
        if ($this->uploadsDir !== '' && is_dir($this->uploadsDir)) {
            $this->removeTree($this->uploadsDir);
        }
        parent::tearDown();
    }

    public function testRelatedParity(): void
    {
        $raw = file_get_contents(APP_ROOT . '/tests/fixtures/demo-parity.json');
        if ($raw === false) {
            $this->fail('Missing demo-parity.json');
        }
        /** @var array{related: array<string, list<string>>} $parity */
        $parity = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        foreach ($parity['related'] as $slug => $expected) {
            $product = $this->snapshot->productBySlug($slug);
            $this->assertTrue($product !== null, 'missing product ' . $slug);
            $related = RelatedProducts::for($this->snapshot, $product);
            $ids = [];
            foreach ($related as $item) {
                $ids[] = (string) $item['slug'];
            }
            $this->assertSame($expected, $ids, 'related for ' . $slug);
        }
    }

    public function testDefaultSize(): void
    {
        $pocket = $this->snapshot->productBySlug('pocket');
        $this->assertTrue($pocket !== null);
        $view = ProductView::build($this->snapshot, $this->repo, $pocket, null, '2026-12-24');
        $this->assertSame('160/200', $view['size']);

        $viewBad = ProductView::build($this->snapshot, $this->repo, $pocket, '999/999', '2026-12-24');
        $this->assertSame('160/200', $viewBad['size']);

        $bonnell = $this->snapshot->productBySlug('bonnell');
        $this->assertTrue($bonnell !== null);
        $viewB = ProductView::build($this->snapshot, $this->repo, $bonnell, null, '2026-12-24');
        $this->assertSame('82/190', $viewB['size']);

        $bed = $this->snapshot->productBySlug('storage-bed');
        $this->assertTrue($bed !== null);
        $viewBed = ProductView::build($this->snapshot, $this->repo, $bed, null, '2026-12-24');
        $this->assertNull($viewBed['size']);
    }

    public function testStockText(): void
    {
        $sofa = $this->snapshot->productBySlug('corner-sofa');
        $this->assertTrue($sofa !== null);
        $view = ProductView::build($this->snapshot, $this->repo, $sofa, null, '2026-12-24');
        $this->assertSame('По поръчка · 10–15 дни', $view['stockText']);
    }

    public function testSpecsAddSelectedSize(): void
    {
        $pocket = $this->snapshot->productBySlug('pocket');
        $this->assertTrue($pocket !== null);
        $view = ProductView::build($this->snapshot, $this->repo, $pocket, '90/200', '2026-12-24');
        $last = $view['specs'][count($view['specs']) - 1];
        $this->assertSame('Избран размер', $last['label']);
        $this->assertSame('90 × 200 см', $last['value']);
    }

    public function testInstallment(): void
    {
        $pocket = $this->snapshot->productBySlug('pocket');
        $this->assertTrue($pocket !== null);
        $view = ProductView::build($this->snapshot, $this->repo, $pocket, '160/200', '2026-12-24');
        $this->assertSame(44925, $view['price']->priceCents);
        $this->assertSame(3744, $view['installmentCents']);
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
