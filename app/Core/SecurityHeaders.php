<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Stub for Task 6. Full header set arrives in Task 10.
 */
final class SecurityHeaders
{
    public static function apply(Response $response, Request $request): Response
    {
        return $response;
    }
}
