<?php
declare(strict_types=1);

namespace App\Services;

final readonly class Offer
{
    public function __construct(
        public ?string $size,
        public int $priceCents,
        public ?int $oldCents,
        public bool $from,
        public bool $madeToOrder,
        public string $badge,
    ) {
    }
}
