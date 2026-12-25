<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\CatalogRepository;

final class CartQuote
{
    private const UNAVAILABLE_REASON = 'Продуктът вече не е наличен.';

    public function __construct(
        private CatalogRepository $catalog,
        private Clock $clock,
    ) {
    }

    /**
     * @return list<array{slug: string, size: ?string, quantity: int}>
     */
    public static function normalizeItems(mixed $raw): array
    {
        if (!is_array($raw) || !array_is_list($raw)) {
            return [];
        }

        /** @var array<string, array{slug: string, size: ?string, quantity: int}> $merged */
        $merged = [];
        /** @var list<string> $order */
        $order = [];

        foreach ($raw as $item) {
            if (!is_array($item) || array_is_list($item)) {
                continue;
            }

            $slug = $item['slug'] ?? null;
            if (!is_string($slug) || $slug === '' || mb_strlen($slug, 'UTF-8') > 120) {
                continue;
            }

            $sizeRaw = $item['size'] ?? null;
            if ($sizeRaw === null || $sizeRaw === '') {
                $size = null;
            } elseif (!is_string($sizeRaw)) {
                continue;
            } else {
                try {
                    $size = Validator::size($sizeRaw);
                } catch (ValidationException) {
                    continue;
                }
            }

            $quantity = $item['quantity'] ?? null;
            if (!is_int($quantity) || $quantity < 1 || $quantity > 99) {
                continue;
            }

            $key = $slug . '|' . ($size ?? '');
            if (isset($merged[$key])) {
                $merged[$key]['quantity'] = min(99, $merged[$key]['quantity'] + $quantity);
                continue;
            }

            $merged[$key] = [
                'slug' => $slug,
                'size' => $size,
                'quantity' => $quantity,
            ];
            $order[] = $key;
        }

        $out = [];
        foreach (array_slice($order, 0, 50) as $key) {
            $out[] = $merged[$key];
        }
        return $out;
    }

    /**
     * @param list<array{slug: string, size: ?string, quantity: int}> $items
     * @return array{
     *   lines: list<array<string, mixed>>,
     *   unavailable: list<array{key: string, slug: string, size: ?string, quantity: int, reason: string}>,
     *   count: int,
     *   totalCents: int
     * }
     */
    public function quote(array $items): array
    {
        $snapshot = $this->catalog->activeSnapshot();
        $today = $this->clock->todaySofia();

        $lines = [];
        $unavailable = [];
        $count = 0;
        $totalCents = 0;

        foreach ($items as $item) {
            $slug = $item['slug'];
            $size = $item['size'];
            $quantity = $item['quantity'];
            $key = $slug . '|' . ($size ?? '');

            $product = $snapshot->productBySlug($slug);
            if ($product === null) {
                $unavailable[] = [
                    'key' => $key,
                    'slug' => $slug,
                    'size' => $size,
                    'quantity' => $quantity,
                    'reason' => self::UNAVAILABLE_REASON,
                ];
                continue;
            }

            $variant = $this->matchVariant($snapshot, $product, $size);
            if ($variant === null) {
                $unavailable[] = [
                    'key' => $key,
                    'slug' => $slug,
                    'size' => $size,
                    'quantity' => $quantity,
                    'reason' => self::UNAVAILABLE_REASON,
                ];
                continue;
            }

            /** @var PriceRule $rule */
            $rule = $variant['rule'];
            $priced = Pricing::calculate($rule, $today);
            $unitCents = $priced->priceCents;
            if ($unitCents <= 0) {
                // A free item is never a real offer; never let it into a cart or an order.
                $unavailable[] = [
                    'key' => $key,
                    'slug' => $slug,
                    'size' => $size,
                    'quantity' => $quantity,
                    'reason' => self::UNAVAILABLE_REASON,
                ];
                continue;
            }
            $lineCents = $unitCents * $quantity;

            $image = $product['image'] ?? null;
            $imageUrl = null;
            $imageWidth = null;
            $imageHeight = null;
            if (is_array($image) && ($image['thumbPath'] ?? '') !== '') {
                $imageUrl = '/uploads/' . ltrim((string) $image['thumbPath'], '/');
                $imageWidth = (int) ($image['thumbWidth'] ?? 0);
                $imageHeight = (int) ($image['thumbHeight'] ?? 0);
            }

            $query = $size !== null ? ['size' => $size] : [];
            $lines[] = [
                'key' => $key,
                'slug' => $slug,
                'size' => $size,
                'quantity' => $quantity,
                'productId' => (int) $product['id'],
                'variantId' => (int) $variant['id'],
                'name' => (string) $product['name'],
                'code' => (string) $product['code'],
                'imageUrl' => $imageUrl,
                'imageWidth' => $imageWidth,
                'imageHeight' => $imageHeight,
                'url' => url(product_path($product), $query),
                'unitCents' => $unitCents,
                'regularCents' => $rule->regularCents,
                'lineCents' => $lineCents,
                'madeToOrder' => (bool) $variant['madeToOrder'],
            ];
            $count += $quantity;
            $totalCents += $lineCents;
        }

        return [
            'lines' => $lines,
            'unavailable' => $unavailable,
            'count' => $count,
            'totalCents' => $totalCents,
        ];
    }

    /**
     * @param array<string, mixed> $product
     * @return array<string, mixed>|null
     */
    private function matchVariant(CatalogSnapshot $snapshot, array $product, ?string $size): ?array
    {
        $display = $snapshot->displayVariants($product);
        if ($display === []) {
            return null;
        }

        $hasSized = false;
        foreach ($display as $variant) {
            if (($variant['size'] ?? null) !== null) {
                $hasSized = true;
                break;
            }
        }

        if ($hasSized) {
            if ($size === null) {
                return null;
            }
            foreach ($display as $variant) {
                if (($variant['size'] ?? null) === $size) {
                    return $variant;
                }
            }
            return null;
        }

        // Unsized product: only size null is valid.
        if ($size !== null) {
            return null;
        }
        return $display[0];
    }
}
