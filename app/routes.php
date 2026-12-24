<?php
declare(strict_types=1);

use App\Controllers\Admin\AccountController;
use App\Controllers\Admin\AuthController;
use App\Controllers\Admin\EditorController;
use App\Controllers\AdminApi\ContentApi;
use App\Controllers\AdminApi\ImageApi;
use App\Controllers\Api\CartApi;
use App\Controllers\Api\OrderApi;
use App\Controllers\Store\CatalogController;
use App\Controllers\Store\HomeController;
use App\Controllers\Store\LegacyRedirectController;
use App\Controllers\Store\OrderController;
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
    $r->get('/order', [OrderController::class, 'show']);
    foreach (['about', 'stores', 'delivery', 'payments', 'installments', 'returns', 'terms', 'privacy'] as $page) {
        $r->get('/' . $page, [PageController::class, 'show']);
    }

    $r->post('/api/cart/quote', [CartApi::class, 'quote'], ['sameOrigin', 'json:16384']);
    $r->post('/api/orders', [OrderApi::class, 'create'], ['sameOrigin', 'json:32768']);

    // Admin auth (stage 06) — password only (no 2FA).
    $r->get('/admin/portal', [AuthController::class, 'portalForm'], ['session']);
    $r->post('/admin/portal', [AuthController::class, 'portalSubmit'], ['session', 'sameOrigin', 'csrf']);
    $r->post('/admin/logout', [AuthController::class, 'logout'], ['session', 'sameOrigin', 'csrf']);
    $r->get('/admin/account', [AccountController::class, 'show'], ['session', 'auth']);
    $r->post('/admin/account/password', [AccountController::class, 'changePassword'], ['session', 'auth', 'sameOrigin', 'csrf']);

    // Admin images (stage 07).
    $r->post('/api/admin/images', [ImageApi::class, 'upload'], ['session', 'auth', 'sameOrigin', 'csrf']);
    $r->post('/api/admin/images/{id:\d+}/cutout', [ImageApi::class, 'setCutout'], ['session', 'auth', 'sameOrigin', 'csrf']);

    // Admin content groups (stage 08).
    $r->get('/api/admin/content/groups/{id:[a-z0-9.]+}', [ContentApi::class, 'show'], ['session', 'auth']);
    $r->post('/api/admin/content/groups/{id:[a-z0-9.]+}', [ContentApi::class, 'save'], ['session', 'auth', 'sameOrigin', 'csrf']);

    // Admin twins — catch-all after every other /admin route (stage 08).
    $r->get('/admin', [EditorController::class, 'show'], ['session', 'auth']);
    $r->get('/admin/{path:.+}', [EditorController::class, 'show'], ['session', 'auth']);

    // Legacy demo URLs (stage 04).
    $r->get('/index.html', [LegacyRedirectController::class, 'home']);
    $r->get('/mobile.html', [LegacyRedirectController::class, 'home']);
    $r->get('/categories.html', [LegacyRedirectController::class, 'categories']);
    $r->get('/category.html', [LegacyRedirectController::class, 'category']);
    $r->get('/product.html', [LegacyRedirectController::class, 'product']);
    $r->get('/404.html', [LegacyRedirectController::class, 'notFound']);
    $r->get('/order.html', [LegacyRedirectController::class, 'order']);
    foreach (['about', 'stores', 'delivery', 'payments', 'installments', 'returns', 'terms', 'privacy'] as $page) {
        $r->get('/' . $page . '.html', [LegacyRedirectController::class, 'info']);
    }
};
