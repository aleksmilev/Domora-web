<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Editor JSON helpers for product rules and blank defaults (demo productModel / rule shape).
 */
final class ProductModel
{
    /**
     * @return array{
     *   regularCents: int,
     *   discount: bool,
     *   kind: string,
     *   value: int,
     *   display: string,
     *   start: null,
     *   end: null
     * }
     */
    public static function blankRule(): array
    {
        return [
            'regularCents' => 0,
            'discount' => false,
            'kind' => 'percent',
            'value' => 0,
            'display' => 'percent',
            'start' => null,
            'end' => null,
        ];
    }

    /**
     * @return array{
     *   regularCents: int,
     *   discount: bool,
     *   kind: string,
     *   value: int,
     *   display: string,
     *   start: ?string,
     *   end: ?string
     * }
     */
    public static function ruleToEditor(PriceRule $rule): array
    {
        $discount = $rule->kind !== null;
        return [
            'regularCents' => $rule->regularCents,
            'discount' => $discount,
            'kind' => $rule->kind ?? 'percent',
            'value' => $discount ? $rule->value : 0,
            'display' => $rule->display,
            'start' => $rule->start,
            'end' => $rule->end,
        ];
    }

    /**
     * Map editor Rule JSON to product_variants discount columns.
     *
     * @param array<string, mixed> $rule
     * @return array{
     *   regular_price_cents: int,
     *   discount_kind: ?string,
     *   discount_value: int,
     *   discount_display: string,
     *   discount_start: ?string,
     *   discount_end: ?string
     * }
     */
    public static function ruleToColumns(array $rule): array
    {
        $discount = !empty($rule['discount']);
        $kind = null;
        $value = 0;
        if ($discount) {
            $rawKind = $rule['kind'] ?? 'percent';
            $kind = ($rawKind === 'amount') ? 'amount' : 'percent';
            $value = (int) ($rule['value'] ?? 0);
        }

        $display = ($rule['display'] ?? 'percent') === 'amount' ? 'amount' : 'percent';
        $start = self::nullableDate($rule['start'] ?? null);
        $end = self::nullableDate($rule['end'] ?? null);

        return [
            'regular_price_cents' => max(0, (int) ($rule['regularCents'] ?? 0)),
            'discount_kind' => $kind,
            'discount_value' => $value,
            'discount_display' => $display,
            'discount_start' => $start,
            'discount_end' => $end,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function blankEditor(?int $categoryId): array
    {
        $ids = $categoryId !== null ? [$categoryId] : [];
        return [
            'id' => null,
            'slug' => null,
            'updatedAt' => null,
            'name' => '',
            'code' => '',
            'primaryCategoryId' => $categoryId,
            'categoryIds' => $ids,
            'info' => '',
            'description' => '',
            'madeToOrder' => false,
            'deliveryText' => '2–5 работни дни',
            'typeCode' => null,
            'firmnessCode' => null,
            'heightCode' => null,
            'defaultSize' => null,
            'mainImage' => null,
            'gallery' => [],
            'base' => self::blankRule(),
            'variants' => [],
            'specs' => [],
            'archived' => false,
        ];
    }

    private static function nullableDate(mixed $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        return $value;
    }
}
