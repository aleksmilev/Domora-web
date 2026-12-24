<?php
declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\ForbiddenException;
use App\Core\Request;
use App\Core\Response;

final class SameOrigin
{
    /** @param callable(Request): Response $next */
    public function handle(Request $request, callable $next): Response
    {
        if ($request->method() === 'POST') {
            $expected = self::originFromUrl((string) config('app_url'));
            $actual = self::requestOrigin($request);
            if ($actual === null || strcasecmp($actual, $expected) !== 0) {
                throw new ForbiddenException(
                    'Невалидна заявка. Презаредете страницата.',
                    'origin'
                );
            }
        }

        return $next($request);
    }

    private static function requestOrigin(Request $request): ?string
    {
        $origin = $request->header('Origin');
        if (is_string($origin) && $origin !== '') {
            return self::originFromUrl($origin);
        }

        $referer = $request->header('Referer');
        if (is_string($referer) && $referer !== '') {
            return self::originFromUrl($referer);
        }

        return null;
    }

    private static function originFromUrl(string $url): string
    {
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return '';
        }
        $origin = strtolower($parts['scheme']) . '://' . strtolower($parts['host']);
        if (isset($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }
        return $origin;
    }
}
