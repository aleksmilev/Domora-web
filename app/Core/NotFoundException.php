<?php
declare(strict_types=1);

namespace App\Core;

class NotFoundException extends HttpException
{
    public function __construct(string $message = 'Страницата не е намерена.')
    {
        parent::__construct(404, 'not_found', $message);
    }
}
