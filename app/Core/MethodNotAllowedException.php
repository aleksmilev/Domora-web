<?php
declare(strict_types=1);

namespace App\Core;

class MethodNotAllowedException extends HttpException
{
    /** @param list<string> $allowed */
    public function __construct(public readonly array $allowed)
    {
        parent::__construct(405, 'method_not_allowed', 'Method not allowed.');
    }
}
