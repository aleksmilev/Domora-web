<?php
declare(strict_types=1);

namespace App\Services;

final class Pricing
{
    /**
     * @return 'none'|'scheduled'|'active'|'expired'
     */
    public static function status(PriceRule $r, string $today): string
    {
        if ($r->kind === null || $r->value === 0) {
            return 'none';
        }
        if ($r->start !== null && $today < $r->start) {
            return 'scheduled';
        }
        if ($r->end !== null && $today > $r->end) {
            return 'expired';
        }
        return 'active';
    }

    public static function calculate(PriceRule $r, string $today): PriceResult
    {
        $status = self::status($r, $today);
        $regular = $r->regularCents;
        $savings = 0;

        if ($status === 'active') {
            if ($r->kind === 'amount') {
                $savings = min($r->value, $regular);
            } elseif ($r->kind === 'percent') {
                $savings = (int) round($regular * min($r->value, 10000) / 10000);
            }
        }

        $price = $regular - $savings;
        $old = $savings > 0 ? $regular : null;

        return new PriceResult($price, $old, $r->display, $status);
    }

    public static function badge(PriceResult $p): string
    {
        if ($p->oldCents === null) {
            return '';
        }
        $minus = "\u{2212}";
        if ($p->display === 'amount') {
            return $minus . money($p->oldCents - $p->priceCents);
        }
        return $minus . $p->percentOff() . '%';
    }
}
