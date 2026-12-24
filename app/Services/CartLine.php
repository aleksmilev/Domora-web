<?php
declare(strict_types=1);

namespace App\Services;

/** Normalized cart line before server-side quoting. */
final readonly class CartLine
{
    public function __construct(
        public string $slug,
        public ?string $size,
        public int $quantity,
    ) {
    }

    public function key(): string
    {
        return $this->slug . '|' . ($this->size ?? '');
    }
}
