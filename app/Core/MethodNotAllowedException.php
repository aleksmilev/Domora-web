<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Path matched a route for another HTTP method. Task 6 folds this into HttpException.
 */
class MethodNotAllowedException extends \RuntimeException
{
    /** @param list<string> $allowed */
    public function __construct(public readonly array $allowed)
    {
        parent::__construct('Method not allowed.');
    }
}
