<?php
declare(strict_types=1);

namespace App\Core;

class TooManyRequestsException extends HttpException
{
    public function __construct(string $message = 'Твърде много опити. Опитайте отново след малко.')
    {
        parent::__construct(429, 'rate_limited', $message);
    }
}
