<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ValidationException;

final readonly class ListingQuery
{
    /**
     * @param 'category'|'offers'|'search'|'unknown' $mode
     * @param list<string> $sizes
     * @param list<string> $types
     * @param list<string> $firmness
     * @param list<string> $heights
     * @param list<string> $stock
     */
    public function __construct(
        public string $mode,
        public ?string $categorySlug,
        public ?string $group,
        public string $q,
        public array $sizes,
        public array $types,
        public array $firmness,
        public array $heights,
        public array $stock,
        public ?int $minCents,
        public ?int $maxCents,
        public int $sort,
        public bool $priceError,
        public int $page = 1,
    ) {
    }

    /**
     * @param array<string, mixed> $query
     * @param 'category'|'offers'|'search'|'unknown' $mode
     */
    public static function fromQuery(array $query, string $mode, ?string $slug): self
    {
        $sizes = self::listParam($query, 'size');
        $sizes = array_values(array_filter(
            $sizes,
            static fn (string $s): bool => preg_match('/^\d{2,3}\/\d{2,3}$/', $s) === 1
        ));

        $types = self::filterAllowed(self::listParam($query, 'type'), array_keys(Attributes::TYPES));
        $firmness = self::filterAllowed(self::listParam($query, 'firmness'), array_keys(Attributes::FIRMNESS));
        $heights = self::filterAllowed(self::listParam($query, 'height'), array_keys(Attributes::HEIGHTS));
        $stock = self::filterAllowed(self::listParam($query, 'stock'), array_keys(Attributes::STOCK));

        $priceError = false;
        $minCents = null;
        $maxCents = null;
        try {
            if (array_key_exists('min', $query) && $query['min'] !== null && $query['min'] !== '') {
                $minCents = MoneyInput::parseEuro(is_string($query['min']) ? $query['min'] : (string) $query['min']);
            }
            if (array_key_exists('max', $query) && $query['max'] !== null && $query['max'] !== '') {
                $maxCents = MoneyInput::parseEuro(is_string($query['max']) ? $query['max'] : (string) $query['max']);
            }
        } catch (ValidationException) {
            $priceError = true;
            $minCents = null;
            $maxCents = null;
        }
        if (!$priceError && $minCents !== null && $maxCents !== null && $minCents > $maxCents) {
            $priceError = true;
            $minCents = null;
            $maxCents = null;
        }

        $sortRaw = $query['sort'] ?? 0;
        if (is_int($sortRaw)) {
            $sort = $sortRaw;
        } elseif (is_string($sortRaw) && preg_match('/^-?\d+$/', $sortRaw) === 1) {
            $sort = (int) $sortRaw;
        } else {
            $sort = 0;
        }
        if ($sort < 0 || $sort > 3) {
            $sort = 0;
        }

        $pageRaw = $query['page'] ?? 1;
        $page = (is_int($pageRaw) || (is_string($pageRaw) && preg_match('/^\d{1,6}$/', $pageRaw) === 1))
            ? max(1, (int) $pageRaw)
            : 1;

        $q = isset($query['q']) && is_scalar($query['q']) ? trim(mb_substr((string) $query['q'], 0, 100, 'UTF-8')) : '';
        $group = isset($query['group']) ? trim((string) $query['group']) : null;
        if ($group === '') {
            $group = null;
        }

        return new self(
            $mode,
            $slug,
            $group,
            $q,
            $sizes,
            $types,
            $firmness,
            $heights,
            $stock,
            $minCents,
            $maxCents,
            $sort,
            $priceError,
            $page,
        );
    }

    /**
     * @param array<string, mixed> $query
     * @return list<string>
     */
    private static function listParam(array $query, string $key): array
    {
        if (!array_key_exists($key, $query)) {
            return [];
        }
        $raw = $query[$key];
        if (is_array($raw)) {
            $out = [];
            foreach ($raw as $item) {
                if (is_string($item) || is_int($item) || is_float($item)) {
                    $out[] = (string) $item;
                }
            }
            return $out;
        }
        if (!is_string($raw) && !is_int($raw) && !is_float($raw)) {
            return [];
        }
        $parts = explode(',', (string) $raw);
        $out = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '') {
                $out[] = $part;
            }
        }
        return $out;
    }

    /**
     * @param list<string> $values
     * @param list<string>|array<int|string, string> $allowed
     * @return list<string>
     */
    private static function filterAllowed(array $values, array $allowed): array
    {
        $allowedList = array_values(array_map('strval', $allowed));
        $out = [];
        foreach ($values as $value) {
            if (in_array($value, $allowedList, true)) {
                $out[] = $value;
            }
        }
        return $out;
    }
}
