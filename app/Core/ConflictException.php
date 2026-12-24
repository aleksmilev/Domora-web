<?php
declare(strict_types=1);

namespace App\Core;

class ConflictException extends HttpException
{
    public function __construct(string $message = 'Конфликт при записа.', ?string $field = null, string $code = 'conflict')
    {
        parent::__construct(409, $code, $message, $field);
    }
}
