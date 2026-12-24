<?php
declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Auth;
use App\Core\Kernel;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

final class StartSession
{
    public function __construct(private Session $session)
    {
    }

    /** @param callable(Request): Response $next */
    public function handle(Request $request, callable $next): Response
    {
        $this->session->start();
        if (Kernel::hasInstance()) {
            $container = Kernel::instance()->container();
            if ($container->has(Auth::class)) {
                /** @var Auth $auth */
                $auth = $container->get(Auth::class);
                $auth->clearMemo();
            }
        }
        return $next($request);
    }
}
