<?php
declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Csrf;
use App\Core\ForbiddenException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

final class VerifyCsrf
{
    public function __construct(private Session $session)
    {
    }

    /** @param callable(Request): Response $next */
    public function handle(Request $request, callable $next): Response
    {
        if ($request->method() === 'POST') {
            $given = $request->header('X-CSRF-Token');
            if (!is_string($given) || $given === '') {
                $body = $request->input('_csrf');
                $given = is_string($body) ? $body : null;
            }
            if (!Csrf::check($this->session, $given)) {
                throw new ForbiddenException(
                    'Невалидна заявка. Презаредете страницата.',
                    'csrf'
                );
            }
        }

        return $next($request);
    }
}
