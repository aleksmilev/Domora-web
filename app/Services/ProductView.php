<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\CatalogRepository;

final class ProductView
{
    /**
     * @param array<string, mixed> $product
     * @return array{
     *   product: array<string, mixed>,
     *   size: ?string,
     *   sizes: list<string>,
     *   variantsJson: list<array{size: ?string, priceCents: int, oldCents: ?int, badge: string, savingsText: string, madeToOrder: bool}>,
     *   price: PriceResult,
     *   stockText: string,
     *   specs: list<array{label: string, value: string}>,
     *   gallery: list<array<string, mixed>>,
     *   related: list<array{product: array<string, mixed>, offer: Offer}>,
     *   installmentCents: int,
     *   saveText: string
     * }
     */
    public static function build(
        CatalogSnapshot $s,
        CatalogRepository $repo,
        array $product,
        ?string $requestedSize,
        string $today,
    ): array {
        $display = $s->displayVariants($product);
        $sizes = [];
        foreach ($display as $variant) {
            if (is_string($variant['size'])) {
                $sizes[] = $variant['size'];
            }
        }

        $size = null;
        if ($requestedSize !== null && in_array($requestedSize, $sizes, true)) {
            $size = $requestedSize;
        } else {
            $default = $product['defaultSize'] ?? null;
            if (is_string($default) && in_array($default, $sizes, true)) {
                $size = $default;
            } elseif ($sizes !== []) {
                $size = $sizes[0];
            }
        }

        $variantsJson = [];
        foreach ($display as $variant) {
            // Sized products: only sized rows. Unsized: the single base row.
            if ($sizes !== [] && $variant['size'] === null) {
                continue;
            }
            /** @var PriceRule $rule */
            $rule = $variant['rule'];
            $priced = Pricing::calculate($rule, $today);
            $variantsJson[] = [
                'size' => $variant['size'] !== null ? (string) $variant['size'] : null,
                'priceCents' => $priced->priceCents,
                'oldCents' => $priced->oldCents,
                'badge' => Pricing::badge($priced),
                'savingsText' => $priced->oldCents !== null
                    ? 'Спестявате ' . money($priced->savingsCents())
                    : '',
                'madeToOrder' => (bool) $variant['madeToOrder'],
            ];
        }

        $currentVariant = self::variantFor($display, $size);
        if ($currentVariant === null) {
            // Unsized: use the sole display variant.
            $currentVariant = $display[0] ?? null;
        }
        if ($currentVariant === null) {
            $price = new PriceResult(0, null, 'percent', 'none');
            $madeToOrder = (bool) ($product['madeToOrder'] ?? false);
        } else {
            /** @var PriceRule $rule */
            $rule = $currentVariant['rule'];
            $price = Pricing::calculate($rule, $today);
            $madeToOrder = (bool) $currentVariant['madeToOrder'];
        }

        $delivery = (string) ($product['deliveryText'] ?? '');
        $stockText = $madeToOrder
            ? 'По поръчка · ' . $delivery
            : 'В наличност';

        $specs = $repo->specsFor((int) $product['id']);
        if ($size !== null) {
            $specs[] = [
                'label' => 'Избран размер',
                'value' => size_label($size) . ' см',
            ];
        }

        $gallery = $repo->galleryFor((int) $product['id']);

        $listing = new Listing($s, $today);
        $related = [];
        foreach (RelatedProducts::for($s, $product) as $other) {
            $offer = $listing->offerFor($other);
            if ($offer === null) {
                continue;
            }
            $related[] = ['product' => $other, 'offer' => $offer];
        }

        $saveText = ($price->oldCents !== null
                ? 'Спестявате ' . money($price->oldCents - $price->priceCents) . ' · '
                : '')
            . 'Цена с ДДС'
            . ($size !== null ? ' за ' . size_label($size) . ' см' : '');

        return [
            'product' => $product,
            'size' => $size,
            'sizes' => $sizes,
            'variantsJson' => $variantsJson,
            'price' => $price,
            'stockText' => $stockText,
            'specs' => $specs,
            'gallery' => $gallery,
            'related' => $related,
            'installmentCents' => (int) round($price->priceCents / 12),
            'saveText' => $saveText,
        ];
    }

    /**
     * @param list<array<string, mixed>> $display
     * @return array<string, mixed>|null
     */
    private static function variantFor(array $display, ?string $size): ?array
    {
        foreach ($display as $variant) {
            if ($variant['size'] === $size) {
                return $variant;
            }
        }
        return null;
    }
}
