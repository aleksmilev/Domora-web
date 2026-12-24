<?php
declare(strict_types=1);

namespace App\Services;

final readonly class PriceRule
{
    /**
     * @param 'percent'|'amount'|null $kind
     * @param 'percent'|'amount' $display
     */
    public function __construct(
        public int $regularCents,
        public ?string $kind,
        public int $value,
        public string $display,
        public ?string $start,
        public ?string $end,
    ) {
    }

    /**
     * @param array<string, mixed> $row DB product_variants row (snake_case)
     */
    public static function fromVariantRow(array $row): self
    {
        $kind = $row['discount_kind'] ?? null;
        if ($kind !== 'percent' && $kind !== 'amount') {
            $kind = null;
        }
        $display = $row['discount_display'] ?? 'percent';
        if ($display !== 'percent' && $display !== 'amount') {
            $display = 'percent';
        }
        $start = $row['discount_start'] ?? null;
        $end = $row['discount_end'] ?? null;

        return new self(
            (int) $row['regular_price_cents'],
            $kind,
            (int) ($row['discount_value'] ?? 0),
            $display,
            is_string($start) && $start !== '' ? $start : null,
            is_string($end) && $end !== '' ? $end : null,
        );
    }
}
