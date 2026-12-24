<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Stub for Task 2 bootstrap. Full behaviour arrives in Task 6.
 */
final class ErrorHandler
{
    public static function register(): void
    {
        $debug = config('debug', false) === true;
        ini_set('display_errors', $debug ? '1' : '0');
        ini_set('display_startup_errors', $debug ? '1' : '0');
        error_reporting(E_ALL);
    }
}
