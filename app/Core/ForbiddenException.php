<?php
declare(strict_types=1);

namespace App\Core;

class ForbiddenException extends HttpException
{
    public function __construct(
        string $message = 'Невалидна заявка. Презаредете страницата.',
        string $code = 'csrf',
    ) {
        parent::__construct(403, $code, $message);
    }
}
