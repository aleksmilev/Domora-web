<?php
declare(strict_types=1);

namespace App\Core;

final class SecurityHeaders
{
    private const CSP = "default-src 'self'; img-src 'self' data: blob:; style-src 'self'; script-src 'self'; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'";

    public static function apply(Response $response, Request $request): Response
    {
        $response = $response
            ->withHeader('Content-Security-Policy', self::CSP)
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()')
            ->withHeader('X-Frame-Options', 'DENY');

        if (config('security.hsts') === true) {
            $response = $response->withHeader('Strict-Transport-Security', 'max-age=31536000');
        }

        $path = $request->path();
        if (config('env') !== 'production') {
            $response = $response->withHeader('X-Robots-Tag', 'noindex, nofollow');
        }
        if (str_starts_with($path, '/admin') || str_starts_with($path, '/api')) {
            $response = $response
                ->withHeader('Cache-Control', 'no-store')
                ->withHeader('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
