<?php
declare(strict_types=1);

use App\Controllers\Store\HealthController;
use App\Core\Router;

/**
 * Application route table. Each stage appends its routes here.
 *
 * @return callable(Router): void
 */
return static function (Router $r): void {
    $r->get('/_health', [HealthController::class, 'index']);
};
