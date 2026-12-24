<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Domain validation error. Task 6 folds this into the HttpException hierarchy.
 */
class ValidationException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $field = null,
    ) {
        parent::__construct($message);
    }
}
