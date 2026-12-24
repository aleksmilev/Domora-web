<?php
declare(strict_types=1);

use App\Controllers\Store\CatalogController;
use App\Controllers\Store\HealthController;
use App\Controllers\Store\HomeController;
use App\Controllers\Store\PageController;
use App\Controllers\Store\ProductController;
use App\Core\Router;

/**
 * Application route table. Each stage appends its routes here.
 *
 * @return callable(Router): void
 */
return static function (Router $r): void {
    $r->get('/_health', [HealthController::class, 'index']);
    $r->get('/', [HomeController::class, 'index']);
    $r->get('/categories', [CatalogController::class, 'categories']);
    $r->get('/category/{slug}', [CatalogController::class, 'category']);
    $r->get('/product/{slug}', [ProductController::class, 'show']);
    $r->get('/about', [PageController::class, 'about']);
};
