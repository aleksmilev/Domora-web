<?php
declare(strict_types=1);

namespace App\Services;

final class CatalogSnapshot
{
    /** @var array<int, array<string, mixed>> */
    private array $categoriesById = [];

    /** @var array<string, int> */
    private array $categorySlugIndex = [];

    /** @var array<int, array<string, mixed>> */
    private array $productsById = [];

    /** @var list<int> */
    private array $productOrder = [];

    /** @var array<string, int> */
    private array $productSlugIndex = [];

    /** @var array<int, int> */
    private array $categoryPublicIndex = [];

    /** @var array<int, int> */
    private array $productPublicIndex = [];

    /**
     * @param list<array<string, mixed>> $categories display order
     * @param list<array<string, mixed>> $products recommended order
     */
    public function __construct(array $categories, array $products)
    {
        foreach ($categories as $category) {
            $id = (int) $category['id'];
            $this->categoriesById[$id] = $category;
            $this->categorySlugIndex[(string) $category['slug']] = $id;
            if (isset($category['publicId'])) {
                $this->categoryPublicIndex[(int) $category['publicId']] = $id;
            }
        }
        foreach ($products as $product) {
            $id = (int) $product['id'];
            $this->productsById[$id] = $product;
            $this->productOrder[] = $id;
            $this->productSlugIndex[(string) $product['slug']] = $id;
            if (isset($product['publicId'])) {
                $this->productPublicIndex[(int) $product['publicId']] = $id;
            }
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function categories(): array
    {
        return $this->categoriesById;
    }

    /** @return array<string, mixed>|null */
    public function categoryBySlug(string $slug): ?array
    {
        $id = $this->categorySlugIndex[$slug] ?? null;
        return $id === null ? null : $this->categoriesById[$id];
    }

    /** @return array<string, mixed>|null */
    public function categoryByPublicId(int $publicId): ?array
    {
        $id = $this->categoryPublicIndex[$publicId] ?? null;
        return $id === null ? null : $this->categoriesById[$id];
    }

    /** @return array<string, mixed>|null */
    public function productByPublicId(int $publicId): ?array
    {
        $id = $this->productPublicIndex[$publicId] ?? null;
        return $id === null ? null : $this->productsById[$id];
    }

    /** @return list<array<string, mixed>> */
    public function products(): array
    {
        $out = [];
        foreach ($this->productOrder as $id) {
            $out[] = $this->productsById[$id];
        }
        return $out;
    }

    /** @return array<string, mixed>|null */
    public function product(int $id): ?array
    {
        return $this->productsById[$id] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function productBySlug(string $slug): ?array
    {
        $id = $this->productSlugIndex[$slug] ?? null;
        return $id === null ? null : $this->productsById[$id];
    }

    /** @param array<string, mixed> $product */
    public function inCategory(array $product, int $categoryId): bool
    {
        /** @var list<int> $ids */
        $ids = $product['categoryIds'] ?? [];
        return in_array($categoryId, $ids, true);
    }

    /**
     * Sized variants if any, else the base variant alone.
     *
     * @param array<string, mixed> $product
     * @return list<array<string, mixed>>
     */
    public function displayVariants(array $product): array
    {
        /** @var list<array<string, mixed>> $variants */
        $variants = $product['variants'] ?? [];
        $sized = [];
        $hasSized = false;
        $base = null;
        foreach ($variants as $variant) {
            // A variant without a regular price is not priced yet: it is never
            // shown, listed, put in structured data or quoted.
            $priced = self::isPriced($variant);
            if ($variant['size'] === null) {
                $base = $priced ? $variant : null;
            } else {
                $hasSized = true;
                if ($priced) {
                    $sized[] = $variant;
                }
            }
        }
        if ($hasSized) {
            return $sized;
        }
        return $base !== null ? [$base] : [];
    }

    /** @param array<string, mixed> $variant */
    private static function isPriced(array $variant): bool
    {
        $rule = $variant['rule'] ?? null;
        return $rule instanceof PriceRule && $rule->regularCents > 0;
    }

    /**
     * Standard sizes first, then any other sizes in first-seen order.
     *
     * @return list<string>
     */
    public function allSizes(): array
    {
        $seen = [];
        $out = [];
        foreach (Attributes::STANDARD_SIZES as $size) {
            $seen[$size] = true;
            $out[] = $size;
        }
        foreach ($this->productOrder as $id) {
            $product = $this->productsById[$id];
            foreach ($this->displayVariants($product) as $variant) {
                $size = $variant['size'] ?? null;
                if (!is_string($size) || $size === '' || isset($seen[$size])) {
                    continue;
                }
                $seen[$size] = true;
                $out[] = $size;
            }
        }
        return $out;
    }
}
