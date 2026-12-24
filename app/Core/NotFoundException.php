<?php
declare(strict_types=1);

namespace App\Core;

/**
 * No matching route / missing resource. Task 6 folds this into HttpException.
 */
class NotFoundException extends \RuntimeException
{
    public function __construct(string $message = 'Страницата не е намерена.')
    {
        parent::__construct($message);
    }
}
