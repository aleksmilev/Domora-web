<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\PriceResult;
use App\Services\PriceRule;
use App\Services\Pricing;
use App\Services\Seed\DemoPrices;
use App\Testing\TestCase;

final class PricingTest extends TestCase
{
    public function testNoDiscount(): void
    {
        $rule = new PriceRule(15500, null, 0, 'percent', null, null);
        $result = Pricing::calculate($rule, '2026-12-24');
        $this->assertSame(15500, $result->priceCents);
        $this->assertNull($result->oldCents);
        $this->assertSame('none', $result->status);
        $this->assertSame('', Pricing::badge($result));
    }

    public function testZeroValueIsNone(): void
    {
        $rule = new PriceRule(15500, 'percent', 0, 'percent', null, null);
        $this->assertSame('none', Pricing::status($rule, '2026-12-24'));
        $result = Pricing::calculate($rule, '2026-12-24');
        $this->assertSame('none', $result->status);
        $this->assertSame(15500, $result->priceCents);
        $this->assertNull($result->oldCents);
    }

    public function testPercent(): void
    {
        $rule = new PriceRule(59900, 'percent', 2500, 'percent', null, null);
        $result = Pricing::calculate($rule, '2026-12-24');
        $this->assertSame(44925, $result->priceCents);
        $this->assertSame(59900, $result->oldCents);
        $this->assertSame('active', $result->status);
        $this->assertSame("\u{2212}25%", Pricing::badge($result));
    }

    public function testAmountCappedAtRegular(): void
    {
        $rule = new PriceRule(1000, 'amount', 5000, 'amount', null, null);
        $result = Pricing::calculate($rule, '2026-12-24');
        $this->assertSame(0, $result->priceCents);
        $this->assertSame(1000, $result->oldCents);
        $this->assertSame('active', $result->status);
    }

    public function testPercentCappedAt100(): void
    {
        $rule = new PriceRule(10000, 'percent', 15000, 'percent', null, null);
        $result = Pricing::calculate($rule, '2026-12-24');
        $this->assertSame(0, $result->priceCents);
        $this->assertSame(10000, $result->oldCents);
    }

    public function testScheduledBoundary(): void
    {
        $rule = new PriceRule(10000, 'percent', 2500, 'percent', '2027-01-10', null);
        $before = Pricing::calculate($rule, '2027-01-09');
        $this->assertSame('scheduled', $before->status);
        $this->assertSame(10000, $before->priceCents);
        $this->assertNull($before->oldCents);

        $on = Pricing::calculate($rule, '2027-01-10');
        $this->assertSame('active', $on->status);
        $this->assertSame(7500, $on->priceCents);
        $this->assertSame(10000, $on->oldCents);
    }

    public function testExpiredBoundary(): void
    {
        $rule = new PriceRule(10000, 'percent', 2500, 'percent', null, '2027-01-31');
        $on = Pricing::calculate($rule, '2027-01-31');
        $this->assertSame('active', $on->status);

        $after = Pricing::calculate($rule, '2027-02-01');
        $this->assertSame('expired', $after->status);
        $this->assertSame(10000, $after->priceCents);
        $this->assertNull($after->oldCents);
    }

    public function testAmountBadge(): void
    {
        $rule = new PriceRule(48900, 'amount', 9780, 'amount', null, null);
        $result = Pricing::calculate($rule, '2026-12-24');
        $this->assertSame(39120, $result->priceCents);
        $this->assertSame(48900, $result->oldCents);
        $nbsp = "\u{00A0}";
        $this->assertSame("\u{2212}97,80{$nbsp}€", Pricing::badge($result));
    }

    public function testParityWithDemo(): void
    {
        $path = APP_ROOT . '/database/seed/demo-catalog.json';
        $raw = file_get_contents($path);
        if ($raw === false) {
            $this->fail('Missing demo-catalog.json');
        }
        /** @var array{products: list<array<string, mixed>>} $catalog */
        $catalog = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        $parityPath = APP_ROOT . '/tests/fixtures/demo-parity.json';
        $parityRaw = file_get_contents($parityPath);
        if ($parityRaw === false) {
            $this->fail('Missing demo-parity.json');
        }
        /** @var array{prices: list<array{slug: string, size: ?string, price: int, old: ?int}>} $parity */
        $parity = json_decode($parityRaw, true, 512, JSON_THROW_ON_ERROR);

        $bySlug = [];
        foreach ($catalog['products'] as $product) {
            $bySlug[(string) $product['id']] = $product;
        }

        foreach ($parity['prices'] as $entry) {
            $product = $bySlug[$entry['slug']];
            $variant = null;
            foreach (DemoPrices::variantsFor($product) as $row) {
                if ($row['size'] === $entry['size']) {
                    $variant = $row;
                    break;
                }
            }
            if ($variant === null) {
                $this->fail("missing variant {$entry['slug']} / " . ($entry['size'] ?? 'null'));
            }

            $rule = new PriceRule(
                $variant['regularCents'],
                $variant['discountKind'],
                $variant['discountValue'],
                'percent',
                null,
                null
            );
            $result = Pricing::calculate($rule, '2026-12-24');
            $this->assertSame(
                $entry['price'],
                $result->priceCents,
                "price mismatch {$entry['slug']} / " . ($entry['size'] ?? 'null')
            );
            $this->assertSame(
                $entry['old'],
                $result->oldCents,
                "old mismatch {$entry['slug']} / " . ($entry['size'] ?? 'null')
            );
        }
    }

    public function testFromVariantRow(): void
    {
        $rule = PriceRule::fromVariantRow([
            'regular_price_cents' => 59900,
            'discount_kind' => 'percent',
            'discount_value' => 2500,
            'discount_display' => 'percent',
            'discount_start' => null,
            'discount_end' => null,
        ]);
        $this->assertSame(59900, $rule->regularCents);
        $this->assertSame('percent', $rule->kind);
        $this->assertSame(2500, $rule->value);
        $this->assertSame('percent', $rule->display);
        $this->assertNull($rule->start);
        $this->assertNull($rule->end);
    }

    public function testSavingsAndPercentOff(): void
    {
        $withOld = new PriceResult(44925, 59900, 'percent', 'active');
        $this->assertSame(14975, $withOld->savingsCents());
        $this->assertSame(25, $withOld->percentOff());

        $plain = new PriceResult(15500, null, 'percent', 'none');
        $this->assertSame(0, $plain->savingsCents());
        $this->assertSame(0, $plain->percentOff());
    }
}
