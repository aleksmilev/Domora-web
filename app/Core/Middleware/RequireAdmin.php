<?php
declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\UnauthorizedException;

final class RequireAdmin
{
    public function __construct(private Auth $auth)
    {
    }

    /** @param callable(Request): Response $next */
    public function handle(Request $request, callable $next): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            if (str_starts_with($request->path(), '/api/')) {
                throw new UnauthorizedException();
            }
            if ($request->method() === 'GET') {
                $nextPath = $request->path();
                $query = $request->queryAll();
                if ($query !== []) {
                    $nextPath .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
                }
                return Response::redirect('/admin/portal?next=' . rawurlencode($nextPath));
            }
            throw new UnauthorizedException();
        }

        $request->attributes['admin'] = $user;
        return $next($request);
    }
}
