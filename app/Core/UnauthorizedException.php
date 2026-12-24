<?php
declare(strict_types=1);

namespace App\Core;

class UnauthorizedException extends HttpException
{
    public function __construct(string $message = 'Нямате достъп. Влезте отново.')
    {
        parent::__construct(401, 'auth', $message);
    }
}
