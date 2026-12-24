<?php
declare(strict_types=1);

namespace App\Core;

class ValidationException extends HttpException
{
    public function __construct(string $message, ?string $field = null)
    {
        parent::__construct(422, 'validation', $message, $field);
    }
}
