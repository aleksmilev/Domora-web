<?php
declare(strict_types=1);

namespace App\Services\Seed;

final class DemoPrices
{
    /** @var list<string> */
    private const STANDARD_SIZES = ['82/190', '90/200', '120/200', '140/200', '160/200', '180/200'];

    /** @var list<float> */
    private const SIZE_FACTORS = [1.0, 1.08, 1.24, 1.37, 1.48, 1.65];

    /**
     * @param array<string, mixed> $demoProduct
     * @return list<array{size: ?string, regularCents: int, discountKind: ?string, discountValue: int, madeToOrder: bool}>
     */
    public static function variantsFor(array $demoProduct): array
    {
        $madeToOrder = !empty($demoProduct['order']);
        $variants = [];

        $base = self::euroPrices($demoProduct, null);
        $variants[] = self::variantRow(null, $base['regular'], $base['price'], $madeToOrder);

        /** @var list<string> $sizes */
        $sizes = is_array($demoProduct['sizes'] ?? null) ? array_values($demoProduct['sizes']) : [];
        foreach ($sizes as $size) {
            $priced = self::euroPrices($demoProduct, $size);
            $variants[] = self::variantRow($size, $priced['regular'], $priced['price'], $madeToOrder);
        }

        return $variants;
    }

    /**
     * Demo storefront priceFor() in integer cents.
     *
     * @param array<string, mixed> $demoProduct
     * @return array{price: int, old: ?int}
     */
    public static function demoPriceCents(array $demoProduct, ?string $size): array
    {
        $priced = self::euroPrices($demoProduct, $size);
        $priceCents = self::toCents($priced['price']);
        $regularCents = self::toCents($priced['regular']);
        if ($regularCents > $priceCents) {
            return ['price' => $priceCents, 'old' => $regularCents];
        }
        return ['price' => $priceCents, 'old' => null];
    }

    /**
     * @param array<string, mixed> $demoProduct
     * @return array{regular: float, price: float}
     */
    private static function euroPrices(array $demoProduct, ?string $size): array
    {
        $price = (float) ($demoProduct['price'] ?? 0);
        $old = isset($demoProduct['old']) ? (float) $demoProduct['old'] : null;

        /** @var array<string, float|int>|null $sizePrices */
        $sizePrices = is_array($demoProduct['sizePrices'] ?? null) ? $demoProduct['sizePrices'] : null;

        if ($size !== null && $sizePrices !== null && array_key_exists($size, $sizePrices)) {
            $regular = (float) $sizePrices[$size];
            return [
                'regular' => $regular,
                'price' => self::jsRound($regular * 0.75),
            ];
        }

        $factor = 1.0;
        /** @var list<string>|null $sizes */
        $sizes = is_array($demoProduct['sizes'] ?? null) ? $demoProduct['sizes'] : null;
        if ($size !== null && $sizes !== null) {
            $index = array_search($size, self::STANDARD_SIZES, true);
            if ($index !== false && isset(self::SIZE_FACTORS[$index])) {
                $factor = self::SIZE_FACTORS[$index];
            }
        }

        $regularBase = $old ?? $price;
        return [
            'regular' => self::jsRound($regularBase * $factor),
            'price' => self::jsRound($price * $factor),
        ];
    }

    /**
     * @return array{size: ?string, regularCents: int, discountKind: ?string, discountValue: int, madeToOrder: bool}
     */
    private static function variantRow(?string $size, float $regular, float $price, bool $madeToOrder): array
    {
        $regularCents = self::toCents($regular);
        $priceCents = self::toCents($price);
        if ($regularCents > $priceCents) {
            $discountValue = (int) round((1 - ($price / $regular)) * 10000);
            return [
                'size' => $size,
                'regularCents' => $regularCents,
                'discountKind' => 'percent',
                'discountValue' => $discountValue,
                'madeToOrder' => $madeToOrder,
            ];
        }
        return [
            'size' => $size,
            'regularCents' => $regularCents,
            'discountKind' => null,
            'discountValue' => 0,
            'madeToOrder' => $madeToOrder,
        ];
    }

    private static function jsRound(float $n): float
    {
        return round($n, 2, PHP_ROUND_HALF_UP);
    }

    private static function toCents(float $euros): int
    {
        return (int) round($euros * 100, 0, PHP_ROUND_HALF_UP);
    }
}
