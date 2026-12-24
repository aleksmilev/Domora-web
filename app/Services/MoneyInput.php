<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ValidationException;

final class MoneyInput
{
    /**
     * Parse a euro amount string into integer cents.
     * Empty (after trim) → null. Invalid → ValidationException.
     */
    public static function parseEuro(string $input): ?int
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            return null;
        }

        $normalized = str_replace(',', '.', $trimmed);
        if (preg_match('/^\d+(\.\d{1,2})?$/', $normalized) !== 1) {
            throw new ValidationException('Невалидна цена.');
        }

        return (int) round(((float) $normalized) * 100);
    }
}
