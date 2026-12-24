<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Seed\DemoPrices;
use App\Testing\TestCase;

final class DemoPricesTest extends TestCase
{
    /** @var array{products: list<array<string, mixed>>} */
    private array $catalog;

    public function setUp(): void
    {
        parent::setUp();
        $path = APP_ROOT . '/database/seed/demo-catalog.json';
        $raw = file_get_contents($path);
        if ($raw === false) {
            $this->fail('Missing demo-catalog.json; run bin/extract-demo.php');
        }
        /** @var array{products: list<array<string, mixed>>} $data */
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $this->catalog = $data;
    }

    public function testPocketSizes(): void
    {
        $pocket = $this->product('pocket');
        $v160 = $this->variant($pocket, '160/200');
        $this->assertSame(59900, $v160['regularCents']);
        $this->assertSame(44925, DemoPrices::demoPriceCents($pocket, '160/200')['price']);

        $v82 = $this->variant($pocket, '82/190');
        $this->assertSame(32900, $v82['regularCents']);
        $this->assertSame(24675, DemoPrices::demoPriceCents($pocket, '82/190')['price']);
    }

    public function testFactorSizes(): void
    {
        $product = $this->product('cool-memory');
        $v = $this->variant($product, '160/200');
        $this->assertSame(42476, $v['regularCents']);
        $this->assertSame(33981, DemoPrices::demoPriceCents($product, '160/200')['price']);
    }

    public function testUnsizedOnSale(): void
    {
        $product = $this->product('storage-bed');
        $base = $this->variant($product, null);
        $this->assertSame(48900, $base['regularCents']);
        $this->assertSame(39120, DemoPrices::demoPriceCents($product, null)['price']);
        $this->assertSame(2000, $base['discountValue']);
    }

    public function testNoDiscount(): void
    {
        $product = $this->product('bonnell');
        $v = $this->variant($product, '82/190');
        $this->assertSame(15500, $v['regularCents']);
        $this->assertNull($v['discountKind']);
    }

    public function testBaseVariantFirst(): void
    {
        $variants = DemoPrices::variantsFor($this->product('pocket'));
        $this->assertCount(7, $variants);
        $this->assertNull($variants[0]['size']);
    }

    public function testPercentReproducesPrice(): void
    {
        foreach ($this->catalog['products'] as $product) {
            foreach (DemoPrices::variantsFor($product) as $variant) {
                $expected = DemoPrices::demoPriceCents($product, $variant['size'])['price'];
                $fromDiscount = $variant['regularCents']
                    - (int) round($variant['regularCents'] * $variant['discountValue'] / 10000);
                $this->assertSame(
                    $expected,
                    $fromDiscount,
                    ($product['id'] ?? '?') . ' size=' . ($variant['size'] ?? 'null')
                );
            }
        }
    }

    /** @return array<string, mixed> */
    private function product(string $id): array
    {
        foreach ($this->catalog['products'] as $product) {
            if (($product['id'] ?? null) === $id) {
                return $product;
            }
        }
        $this->fail('Product not found: ' . $id);
    }

    /**
     * @param array<string, mixed> $product
     * @return array{size: ?string, regularCents: int, discountKind: ?string, discountValue: int, madeToOrder: bool}
     */
    private function variant(array $product, ?string $size): array
    {
        foreach (DemoPrices::variantsFor($product) as $variant) {
            if ($variant['size'] === $size) {
                return $variant;
            }
        }
        $this->fail('Variant not found for size ' . ($size ?? 'null'));
    }
}
