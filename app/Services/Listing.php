<?php
declare(strict_types=1);

namespace App\Services;

final class Listing
{
    public function __construct(
        private CatalogSnapshot $snapshot,
        private string $today,
    ) {
    }

    /**
     * @param array<string, mixed> $product
     * @param list<string> $sizes
     * @param list<string> $stock
     */
    public function offerFor(
        array $product,
        array $sizes = [],
        ?int $min = null,
        ?int $max = null,
        ?string $fixedSize = null,
        array $stock = [],
        bool $saleOnly = false,
        bool $requireSizedMatch = false,
    ): ?Offer {
        $display = $this->snapshot->displayVariants($product);
        $hasSized = false;
        foreach ($display as $variant) {
            if ($variant['size'] !== null) {
                $hasSized = true;
                break;
            }
        }

        if ($hasSized) {
            $available = [];
            foreach ($display as $variant) {
                if (is_string($variant['size'])) {
                    $available[] = $variant['size'];
                }
            }
            if ($fixedSize !== null && in_array($fixedSize, $available, true)) {
                $choices = [$fixedSize];
            } elseif ($sizes !== []) {
                $choices = array_values(array_filter(
                    $available,
                    static fn (string $s): bool => in_array($s, $sizes, true)
                ));
            } else {
                $choices = $available;
            }
        } elseif ($requireSizedMatch && ($sizes !== [] || $fixedSize !== null)) {
            // Explicit size filter: unsized products have no matching variant.
            $choices = [];
        } else {
            $choices = [null];
        }

        /** @var list<array{size: ?string, price: int, old: ?int, madeToOrder: bool, badge: string}> $priced */
        $priced = [];
        foreach ($choices as $size) {
            $variant = $this->variantForSize($display, $size);
            if ($variant === null) {
                continue;
            }
            if ($stock !== []) {
                $code = !empty($variant['madeToOrder']) ? 'st1' : 'st0';
                if (!in_array($code, $stock, true)) {
                    continue;
                }
            }
            /** @var PriceRule $rule */
            $rule = $variant['rule'];
            $result = Pricing::calculate($rule, $this->today);
            if ($saleOnly && $result->oldCents === null) {
                continue;
            }
            if ($min !== null && $result->priceCents < $min) {
                continue;
            }
            if ($max !== null && $result->priceCents > $max) {
                continue;
            }
            $priced[] = [
                'size' => $size,
                'price' => $result->priceCents,
                'old' => $result->oldCents,
                'madeToOrder' => (bool) $variant['madeToOrder'],
                'badge' => Pricing::badge($result),
            ];
        }

        usort($priced, static fn (array $a, array $b): int => $a['price'] <=> $b['price']);
        $best = $priced[0] ?? null;
        if ($best === null) {
            return null;
        }

        $from = $hasSized && $fixedSize === null && $sizes === [] && $min === null && $max === null;
        return new Offer(
            $best['size'],
            $best['price'],
            $best['old'],
            $from,
            $best['madeToOrder'],
            $best['badge'],
        );
    }

    public function build(ListingQuery $q): ListingResult
    {
        $approx = false;
        $notFound = false;
        $base = [];

        if ($q->mode === 'search') {
            $found = CatalogSearch::search($this->snapshot->products(), $q->q);
            $base = $found['items'];
            $approx = $found['approx'];
            $title = 'Резултати за „' . $q->q . '“';
            $crumb = 'Търсене';
        } elseif ($q->mode === 'offers') {
            $base = $this->offersBase($q->group);
            if ($q->group === 'mattresses') {
                $title = 'Намалени матраци';
            } elseif ($q->group !== null) {
                $cat = $this->snapshot->categoryBySlug($q->group);
                $title = $cat !== null
                    ? 'Промоции – ' . (string) $cat['name']
                    : 'Промоции';
            } else {
                $title = 'Промоции';
            }
            $crumb = $title;
        } elseif ($q->mode === 'unknown') {
            $notFound = true;
            $base = [];
            $title = 'Категорията не е намерена';
            $crumb = $title;
        } else {
            $cat = $q->categorySlug !== null
                ? $this->snapshot->categoryBySlug($q->categorySlug)
                : null;
            if ($cat === null) {
                $notFound = true;
                $base = [];
                $title = 'Категорията не е намерена';
                $crumb = $title;
            } else {
                foreach ($this->snapshot->products() as $product) {
                    if ($this->snapshot->inCategory($product, (int) $cat['id'])) {
                        $base[] = $product;
                    }
                }
                $title = (string) $cat['name'];
                $crumb = $title;
            }
        }

        $documentTitle = $title . ' – ' . brand_name();
        $showFilters = $base !== [];
        $mattressCat = $this->snapshot->categoryBySlug('mattresses');
        $showMattressFilters = false;
        if ($mattressCat !== null && $base !== []) {
            $mattressId = (int) $mattressCat['id'];
            $showMattressFilters = true;
            foreach ($base as $product) {
                if (!$this->snapshot->inCategory($product, $mattressId)) {
                    $showMattressFilters = false;
                    break;
                }
            }
        }

        $allSizes = $this->snapshot->allSizes();
        $sizeQuery = $q->mode === 'search'
            ? CatalogSearch::sizeQuery($q->q, $allSizes)
            : [];
        $hideSizeFacet = $sizeQuery !== [];
        $selectedSizes = $sizeQuery !== [] ? $sizeQuery : $q->sizes;
        $saleOnly = $q->mode === 'offers';
        // Size inferred from search text keeps unsized products (demo). Explicit ?size= drops them.
        $requireSizedMatch = $sizeQuery === [] && $q->sizes !== [];

        $items = $this->filteredOffers(
            $base,
            $q,
            $selectedSizes,
            $saleOnly,
            $requireSizedMatch
        );

        if ($q->sort === 1) {
            usort($items, static fn (array $a, array $b): int => $a['offer']->priceCents <=> $b['offer']->priceCents);
        } elseif ($q->sort === 2) {
            usort($items, static fn (array $a, array $b): int => $b['offer']->priceCents <=> $a['offer']->priceCents);
        } elseif ($q->sort === 3) {
            usort($items, static function (array $a, array $b): int {
                return self::percentOff($b['offer']) <=> self::percentOff($a['offer']);
            });
        }

        $total = count($items);
        $pageSize = max(1, (int) config('catalog.page_size', 24));
        $pageCount = max(1, (int) ceil($total / $pageSize));
        $page = min($q->page, $pageCount);
        $items = array_slice($items, ($page - 1) * $pageSize, $pageSize);

        $facets = $this->buildFacets(
            $base,
            $q,
            $selectedSizes,
            $saleOnly,
            $requireSizedMatch,
            $showMattressFilters,
            $hideSizeFacet,
            $allSizes
        );

        if ($selectedSizes !== []) {
            $contextText = 'Размер: ' . implode(', ', $selectedSizes) . ' см';
        } elseif ($q->mode === 'search') {
            $contextText = ($approx && $base !== []) ? 'Близки съвпадения' : 'Резултати от каталога';
        } elseif ($q->mode === 'offers') {
            $contextText = 'Намалени модели с текуща и предишна цена';
        } else {
            $contextText = 'Цени в евро с ДДС';
        }

        $path = $this->listingPath($q);
        $chips = $this->buildChips($q, $facets, $path);
        $clearAllUrl = $this->clearAllUrl($q, $path);
        $filterCount = count($q->sizes) + count($q->types) + count($q->firmness)
            + count($q->heights) + count($q->stock);
        if ($q->minCents !== null || $q->maxCents !== null) {
            $filterCount++;
        }

        $pageLinks = [];
        if ($pageCount > 1) {
            for ($n = 1; $n <= $pageCount; $n++) {
                $pageLinks[] = $this->buildListingUrl($q, $path, ['page' => $n]);
            }
        }

        $emptyState = null;
        if ($items === []) {
            if ($q->mode === 'search') {
                $heading = 'Няма съвпадения за това търсене';
                $text = 'Опитайте по-кратко търсене или потърсете по вид продукт.';
                $hint = 'Например: диван, матрак 160/200, гардероб.';
                $suggestions = CatalogSearch::suggestions($this->snapshot->products(), $q->q);
            } elseif ($notFound) {
                $heading = 'Няма продукти, отговарящи на избора';
                $text = 'Изберете друга категория.';
                $hint = null;
                $suggestions = [];
            } elseif ($base === []) {
                $heading = 'В тази категория все още няма продукти';
                $text = 'Разгледайте другите категории или се върнете по-късно.';
                $hint = null;
                $suggestions = [];
            } else {
                $heading = 'Няма продукти, отговарящи на избора';
                $text = 'Променете или премахнете някой от филтрите.';
                $hint = null;
                $suggestions = [];
            }
            $emptyState = [
                'heading' => $heading,
                'text' => $text,
                'showClear' => $showFilters && $base !== [],
                'suggestions' => $suggestions,
                'hint' => $hint,
            ];
        }

        return new ListingResult(
            $title,
            $crumb,
            $documentTitle,
            $contextText,
            $items,
            $total,
            $showFilters,
            $showMattressFilters,
            $hideSizeFacet,
            $facets,
            $chips,
            $clearAllUrl,
            $filterCount,
            $approx,
            $emptyState,
            $q->priceError,
            $notFound,
            $page,
            $pageCount,
            $pageLinks,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function offersBase(?string $group): array
    {
        $groupId = null;
        if ($group !== null) {
            $cat = $this->snapshot->categoryBySlug($group);
            if ($cat === null) {
                return [];
            }
            $groupId = (int) $cat['id'];
        }
        $out = [];
        foreach ($this->snapshot->products() as $product) {
            if ($groupId !== null && !$this->snapshot->inCategory($product, $groupId)) {
                continue;
            }
            foreach ($this->snapshot->displayVariants($product) as $variant) {
                /** @var PriceRule $rule */
                $rule = $variant['rule'];
                if (Pricing::status($rule, $this->today) === 'active') {
                    $out[] = $product;
                    break;
                }
            }
        }
        return $out;
    }

    /**
     * @param list<array<string, mixed>> $base
     * @param list<string> $selectedSizes
     * @return list<array{product: array<string, mixed>, offer: Offer}>
     */
    private function filteredOffers(
        array $base,
        ListingQuery $q,
        array $selectedSizes,
        bool $saleOnly,
        bool $requireSizedMatch = false,
    ): array {
        $out = [];
        foreach ($base as $product) {
            if ($q->types !== [] && !in_array((string) ($product['typeCode'] ?? ''), $q->types, true)) {
                continue;
            }
            if ($q->firmness !== [] && !in_array((string) ($product['firmnessCode'] ?? ''), $q->firmness, true)) {
                continue;
            }
            if ($q->heights !== [] && !in_array((string) ($product['heightCode'] ?? ''), $q->heights, true)) {
                continue;
            }
            $offer = $this->offerFor(
                $product,
                $selectedSizes,
                $q->minCents,
                $q->maxCents,
                null,
                $q->stock,
                $saleOnly,
                $requireSizedMatch
            );
            if ($offer === null) {
                continue;
            }
            $out[] = ['product' => $product, 'offer' => $offer];
        }
        return $out;
    }

    /**
     * @param list<array<string, mixed>> $base
     * @param list<string> $selectedSizes
     * @param list<string> $allSizes
     * @return array<string, list<array{id: string, value: string, label: string, count: int, checked: bool, disabled: bool}>>
     */
    private function buildFacets(
        array $base,
        ListingQuery $q,
        array $selectedSizes,
        bool $saleOnly,
        bool $requireSizedMatch,
        bool $showMattressFilters,
        bool $hideSizeFacet,
        array $allSizes,
    ): array {
        $facets = [
            'size' => [],
            'type' => [],
            'firmness' => [],
            'height' => [],
            'stock' => [],
        ];

        if ($showMattressFilters && !$hideSizeFacet) {
            // Standard sizes always, then every other size the listed products
            // actually have (catalog order), plus any size already selected.
            $present = [];
            foreach ($base as $product) {
                foreach ($this->snapshot->displayVariants($product) as $variant) {
                    if (is_string($variant['size'] ?? null)) {
                        $present[$variant['size']] = true;
                    }
                }
            }
            $facetSizes = Attributes::STANDARD_SIZES;
            foreach ($allSizes as $size) {
                if (isset($present[$size]) && !in_array($size, $facetSizes, true)) {
                    $facetSizes[] = $size;
                }
            }
            foreach ($q->sizes as $size) {
                if (!in_array($size, $facetSizes, true)) {
                    $facetSizes[] = $size;
                }
            }
            foreach ($facetSizes as $i => $size) {
                $checked = in_array($size, $q->sizes, true);
                $count = count($this->filteredOffers(
                    $base,
                    $this->withList($q, 'sizes', [$size]),
                    [$size],
                    $saleOnly,
                    true
                ));
                $facets['size'][] = [
                    'id' => 'sz' . $i,
                    'value' => $size,
                    'label' => $size,
                    'count' => $count,
                    'checked' => $checked,
                    'disabled' => $count === 0 && !$checked,
                ];
            }
        }

        if ($showMattressFilters) {
            foreach (Attributes::TYPES as $code => $label) {
                $checked = in_array($code, $q->types, true);
                $count = count($this->filteredOffers(
                    $base,
                    $this->withList($q, 'types', [$code]),
                    $selectedSizes,
                    $saleOnly,
                    $requireSizedMatch
                ));
                $facets['type'][] = [
                    'id' => $code,
                    'value' => $code,
                    'label' => $label,
                    'count' => $count,
                    'checked' => $checked,
                    'disabled' => $count === 0 && !$checked,
                ];
            }
            foreach (Attributes::FIRMNESS as $code => $label) {
                $checked = in_array($code, $q->firmness, true);
                $count = count($this->filteredOffers(
                    $base,
                    $this->withList($q, 'firmness', [$code]),
                    $selectedSizes,
                    $saleOnly,
                    $requireSizedMatch
                ));
                $facets['firmness'][] = [
                    'id' => $code,
                    'value' => $code,
                    'label' => $label,
                    'count' => $count,
                    'checked' => $checked,
                    'disabled' => $count === 0 && !$checked,
                ];
            }
            foreach (Attributes::HEIGHTS as $code => $label) {
                $checked = in_array($code, $q->heights, true);
                $count = count($this->filteredOffers(
                    $base,
                    $this->withList($q, 'heights', [$code]),
                    $selectedSizes,
                    $saleOnly,
                    $requireSizedMatch
                ));
                $facets['height'][] = [
                    'id' => $code,
                    'value' => $code,
                    'label' => $label,
                    'count' => $count,
                    'checked' => $checked,
                    'disabled' => $count === 0 && !$checked,
                ];
            }
        }

        foreach (Attributes::STOCK as $code => $label) {
            $checked = in_array($code, $q->stock, true);
            $count = count($this->filteredOffers(
                $base,
                $this->withList($q, 'stock', [$code]),
                $selectedSizes,
                $saleOnly,
                $requireSizedMatch
            ));
            $facets['stock'][] = [
                'id' => $code,
                'value' => $code,
                'label' => $label,
                'count' => $count,
                'checked' => $checked,
                'disabled' => $count === 0 && !$checked,
            ];
        }

        return $facets;
    }

    /**
     * @param list<string> $values
     */
    private function withList(ListingQuery $q, string $field, array $values): ListingQuery
    {
        return new ListingQuery(
            $q->mode,
            $q->categorySlug,
            $q->group,
            $q->q,
            $field === 'sizes' ? $values : $q->sizes,
            $field === 'types' ? $values : $q->types,
            $field === 'firmness' ? $values : $q->firmness,
            $field === 'heights' ? $values : $q->heights,
            $field === 'stock' ? $values : $q->stock,
            $q->minCents,
            $q->maxCents,
            $q->sort,
            $q->priceError,
        );
    }

    /**
     * @param array<string, list<array{id: string, value: string, label: string, count: int, checked: bool, disabled: bool}>> $facets
     * @return list<array{label: string, removeUrl: string}>
     */
    private function buildChips(ListingQuery $q, array $facets, string $path): array
    {
        $chips = [];
        foreach (['size', 'type', 'firmness', 'height', 'stock'] as $group) {
            foreach ($facets[$group] as $facet) {
                if (!$facet['checked']) {
                    continue;
                }
                $chips[] = [
                    'label' => $facet['label'],
                    'removeUrl' => $this->urlWithout($q, $path, $group, $facet['value']),
                ];
            }
        }
        if ($q->minCents !== null || $q->maxCents !== null) {
            $minLabel = $q->minCents !== null ? money($q->minCents) : '0 €';
            $maxLabel = $q->maxCents !== null ? money($q->maxCents) : 'без максимум';
            $chips[] = [
                'label' => $minLabel . ' – ' . $maxLabel,
                'removeUrl' => $this->urlWithoutPrice($q, $path),
            ];
        }
        return $chips;
    }

    private function listingPath(ListingQuery $q): string
    {
        if ($q->mode === 'search') {
            return '/search';
        }
        if ($q->mode === 'offers') {
            return '/promotions';
        }
        if ($q->categorySlug !== null && $q->categorySlug !== '') {
            $cat = $this->snapshot->categoryBySlug($q->categorySlug);
            return $cat !== null ? category_path($cat) : '/categories';
        }
        return '/categories';
    }

    private function clearAllUrl(ListingQuery $q, string $path): string
    {
        $params = [];
        if ($q->q !== '') {
            $params['q'] = $q->q;
        }
        if ($q->group !== null) {
            $params['group'] = $q->group;
        }
        if ($q->sort !== 0) {
            $params['sort'] = $q->sort;
        }
        return url($path, $params);
    }

    private function urlWithout(ListingQuery $q, string $path, string $group, string $value): string
    {
        $map = [
            'size' => 'sizes',
            'type' => 'types',
            'firmness' => 'firmness',
            'height' => 'heights',
            'stock' => 'stock',
        ];
        $field = $map[$group];
        /** @var list<string> $current */
        $current = $q->{$field};
        $next = array_values(array_filter($current, static fn (string $v): bool => $v !== $value));
        return $this->buildListingUrl($q, $path, [$field => $next]);
    }

    private function urlWithoutPrice(ListingQuery $q, string $path): string
    {
        return $this->buildListingUrl($q, $path, ['minCents' => null, 'maxCents' => null]);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function buildListingUrl(ListingQuery $q, string $path, array $overrides): string
    {
        $sizes = $overrides['sizes'] ?? $q->sizes;
        $types = $overrides['types'] ?? $q->types;
        $firmness = $overrides['firmness'] ?? $q->firmness;
        $heights = $overrides['heights'] ?? $q->heights;
        $stock = $overrides['stock'] ?? $q->stock;
        $min = array_key_exists('minCents', $overrides) ? $overrides['minCents'] : $q->minCents;
        $max = array_key_exists('maxCents', $overrides) ? $overrides['maxCents'] : $q->maxCents;
        $sort = $overrides['sort'] ?? $q->sort;
        $page = (int) ($overrides['page'] ?? 1);

        $params = [];
        if ($q->q !== '') {
            $params['q'] = $q->q;
        }
        if ($q->group !== null) {
            $params['group'] = $q->group;
        }
        if ($sizes !== []) {
            $params['size'] = implode(',', $sizes);
        }
        if ($types !== []) {
            $params['type'] = implode(',', $types);
        }
        if ($firmness !== []) {
            $params['firmness'] = implode(',', $firmness);
        }
        if ($heights !== []) {
            $params['height'] = implode(',', $heights);
        }
        if ($stock !== []) {
            $params['stock'] = implode(',', $stock);
        }
        if ($min !== null) {
            $params['min'] = $this->centsToQuery((int) $min);
        }
        if ($max !== null) {
            $params['max'] = $this->centsToQuery((int) $max);
        }
        if ($sort !== 0) {
            $params['sort'] = $sort;
        }
        if ($page > 1) {
            $params['page'] = $page;
        }
        return url($path, $params);
    }

    private function centsToQuery(int $cents): string
    {
        if ($cents % 100 === 0) {
            return (string) intdiv($cents, 100);
        }
        return rtrim(rtrim(number_format($cents / 100, 2, '.', ''), '0'), '.');
    }

    /**
     * @param list<array<string, mixed>> $display
     * @return array<string, mixed>|null
     */
    private function variantForSize(array $display, ?string $size): ?array
    {
        foreach ($display as $variant) {
            if ($variant['size'] === $size) {
                return $variant;
            }
        }
        return null;
    }

    private static function percentOff(Offer $offer): int
    {
        if ($offer->oldCents === null || $offer->oldCents === 0) {
            return 0;
        }
        return (int) round((1 - ($offer->priceCents / $offer->oldCents)) * 100);
    }
}
