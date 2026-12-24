<?php
declare(strict_types=1);

namespace App\Core;

class PayloadTooLargeException extends HttpException
{
    public function __construct(string $message = 'Файлът или заявката е твърде голяма.')
    {
        parent::__construct(413, 'too_large', $message);
    }
}
