<?php
declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\PayloadTooLargeException;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;

final class JsonBody
{
    public function __construct(private int $maxBytes)
    {
    }

    /** @param callable(Request): Response $next */
    public function handle(Request $request, callable $next): Response
    {
        $contentType = strtolower((string) ($request->header('Content-Type') ?? ''));
        if (!str_starts_with($contentType, 'application/json')) {
            throw new ValidationException('Невалидни данни.');
        }

        $contentLength = $request->header('Content-Length');
        if ($contentLength !== null && ctype_digit($contentLength) && (int) $contentLength > $this->maxBytes) {
            throw new PayloadTooLargeException();
        }

        $body = $request->rawBody();
        if (strlen($body) > $this->maxBytes) {
            throw new PayloadTooLargeException();
        }

        return $next($request);
    }
}
