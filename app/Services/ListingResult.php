<?php
declare(strict_types=1);

namespace App\Services;

final readonly class ListingResult
{
    public const PRICE_ERROR_TEXT = 'Въведете валидни неотрицателни цени. Минималната цена не може да надвишава максималната.';

    /**
     * @param list<array{product: array<string, mixed>, offer: Offer}> $items
     * @param array<string, list<array{id: string, value: string, label: string, count: int, checked: bool, disabled: bool}>> $facets
     * @param list<array{label: string, removeUrl: string}> $chips
     * @param list<string> $pageLinks URL per page, index 0 = page 1 (empty when everything fits on one page)
     * @param array{heading: string, text: string, showClear: bool, suggestions: list<string>, hint: ?string}|null $emptyState
     */
    public function __construct(
        public string $title,
        public string $crumb,
        public string $documentTitle,
        public string $contextText,
        public array $items,
        public int $count,
        public bool $showFilters,
        public bool $showMattressFilters,
        public bool $hideSizeFacet,
        public array $facets,
        public array $chips,
        public string $clearAllUrl,
        public int $filterCount,
        public bool $approx,
        public ?array $emptyState,
        public bool $priceError,
        public bool $notFound,
        public int $page = 1,
        public int $pageCount = 1,
        public array $pageLinks = [],
    ) {
    }
}
