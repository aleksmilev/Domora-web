<?php
declare(strict_types=1);

namespace App\Services;

final class RelatedProducts
{
    /** Copied from demo/assets/app.js line 384; keyed by category slug. */
    public const AFFINITY = [
        'mattresses' => ['accessories', 'beds', 'mattresses'],
        'beds' => ['mattresses', 'accessories', 'bedrooms'],
        'bedrooms' => ['beds', 'wardrobes', 'mattresses'],
        'sofas' => ['dining', 'wardrobes', 'bedrooms'],
        'wardrobes' => ['bedrooms', 'beds', 'dining'],
        'dining' => ['sofas', 'kitchens', 'wardrobes'],
        'kids' => ['beds', 'mattresses', 'wardrobes'],
        'kitchens' => ['dining', 'wardrobes', 'sofas'],
        'accessories' => ['mattresses', 'beds', 'accessories'],
    ];

    /**
     * @param array<string, mixed> $product
     * @return list<array<string, mixed>>
     */
    public static function for(CatalogSnapshot $s, array $product, int $limit = 4): array
    {
        $primarySlug = self::primarySlug($s, $product);
        $groupRank = self::AFFINITY[$primarySlug] ?? ($primarySlug !== '' ? [$primarySlug] : []);
        if ($groupRank === []) {
            return [];
        }

        /** @var list<array{product: array<string, mixed>, rank: int}> $ranked */
        $ranked = [];
        foreach ($s->products() as $other) {
            if ((int) $other['id'] === (int) $product['id']) {
                continue;
            }
            $otherSlug = self::primarySlug($s, $other);
            $rank = array_search($otherSlug, $groupRank, true);
            if ($rank === false) {
                continue;
            }
            $ranked[] = ['product' => $other, 'rank' => (int) $rank];
        }

        usort($ranked, static fn (array $a, array $b): int => $a['rank'] <=> $b['rank']);

        $out = [];
        foreach ($ranked as $row) {
            $out[] = $row['product'];
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }

    /** @param array<string, mixed> $product */
    private static function primarySlug(CatalogSnapshot $s, array $product): string
    {
        $primaryId = $product['primaryCategoryId'] ?? null;
        if ($primaryId === null) {
            return '';
        }
        $categories = $s->categories();
        $cat = $categories[(int) $primaryId] ?? null;
        return $cat !== null ? (string) $cat['slug'] : '';
    }
}
