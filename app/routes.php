<?php
declare(strict_types=1);

use App\Controllers\Store\CatalogController;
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
    $r->get('/', [HomeController::class, 'index']);
    $r->get('/categories', [CatalogController::class, 'categories']);
    $r->get('/category/{slug}', [CatalogController::class, 'category']);
    $r->get('/promotions', [CatalogController::class, 'promotions']);
    $r->get('/search', [CatalogController::class, 'search']);
    $r->get('/product/{slug}', [ProductController::class, 'show']);
    foreach (['about', 'stores', 'delivery', 'payments', 'installments', 'returns', 'terms', 'privacy'] as $page) {
        $r->get('/' . $page, [PageController::class, 'show']);
    }
};
