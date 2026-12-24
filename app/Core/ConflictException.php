<?php
declare(strict_types=1);

namespace App\Core;

class ConflictException extends HttpException
{
    /** @param array<string, mixed> $data */
    public function __construct(
        string $message = 'Конфликт при записа.',
        ?string $field = null,
        string $code = 'conflict',
        array $data = [],
    ) {
        parent::__construct(409, $code, $message, $field, $data);
    }
}
