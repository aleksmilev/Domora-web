<?php
declare(strict_types=1);

namespace App\Services;

final readonly class PriceResult
{
    /**
     * @param 'percent'|'amount' $display
     * @param 'none'|'scheduled'|'active'|'expired' $status
     */
    public function __construct(
        public int $priceCents,
        public ?int $oldCents,
        public string $display,
        public string $status,
    ) {
    }

    public function savingsCents(): int
    {
        if ($this->oldCents === null) {
            return 0;
        }
        return $this->oldCents - $this->priceCents;
    }

    public function percentOff(): int
    {
        if ($this->oldCents === null || $this->oldCents === 0) {
            return 0;
        }
        return (int) round((1 - ($this->priceCents / $this->oldCents)) * 100);
    }
}
