<?php
declare(strict_types=1);

use App\Controllers\Admin\AccountController;
use App\Controllers\Admin\AuthController;
use App\Controllers\Admin\EditorController;
use App\Controllers\Admin\ManageController;
use App\Controllers\AdminApi\CategoryApi;
use App\Controllers\AdminApi\ContentApi;
use App\Controllers\AdminApi\HomeApi;
use App\Controllers\AdminApi\ImageApi;
use App\Controllers\AdminApi\OrderAdminApi;
use App\Controllers\AdminApi\ProductApi;
use App\Controllers\AdminApi\PromotionApi;
use App\Controllers\Api\CartApi;
use App\Controllers\Api\OrderApi;
use App\Controllers\Store\CatalogController;
use App\Controllers\Store\HomeController;
use App\Controllers\Store\LegacyRedirectController;
use App\Controllers\Store\OrderController;
use App\Controllers\Store\PageController;
use App\Controllers\Store\ProductController;
use App\Controllers\Store\RobotsController;
use App\Controllers\Store\SitemapController;
use App\Core\Router;

/**
 * Application route table. Each stage appends its routes here.
 *
 * @return callable(Router): void
 */
return static function (Router $r): void {
    $r->get('/', [HomeController::class, 'index'], ['cache']);
    $r->get('/categories', [CatalogController::class, 'categories'], ['cache']);
    $r->get('/category/{slug}', [CatalogController::class, 'category'], ['cache']);
    $r->get('/promotions', [CatalogController::class, 'promotions'], ['cache']);
    $r->get('/search', [CatalogController::class, 'search'], ['cache']);
    $r->get('/product/{slug}', [ProductController::class, 'show'], ['cache']);
    $r->get('/order', [OrderController::class, 'show'], ['cache']);
    $r->get('/sitemap.xml', [SitemapController::class, 'show'], ['cache']);
    $r->get('/robots.txt', [RobotsController::class, 'show'], ['cache']);
    foreach (['about', 'stores', 'delivery', 'payments', 'installments', 'returns', 'terms', 'privacy'] as $page) {
        $r->get('/' . $page, [PageController::class, 'show'], ['cache']);
    }

    $r->post('/api/cart/quote', [CartApi::class, 'quote'], ['sameOrigin', 'json:16384']);
    $r->post('/api/orders', [OrderApi::class, 'create'], ['sameOrigin', 'json:32768']);

    // Admin auth (stage 06) — password only (no 2FA).
    $r->get('/admin/portal', [AuthController::class, 'portalForm'], ['session']);
    $r->post('/admin/portal', [AuthController::class, 'portalSubmit'], ['session', 'sameOrigin', 'csrf']);
    $r->post('/admin/logout', [AuthController::class, 'logout'], ['session', 'sameOrigin', 'csrf']);
    $r->get('/admin/account', [AccountController::class, 'show'], ['session', 'auth']);
    $r->post('/admin/account/password', [AccountController::class, 'changePassword'], ['session', 'auth', 'sameOrigin', 'csrf']);
    $r->get('/admin/manage', [ManageController::class, 'show'], ['session', 'auth']);

    // Admin images (stage 07).
    $r->post('/api/admin/images', [ImageApi::class, 'upload'], ['session', 'auth', 'sameOrigin', 'csrf']);
    $r->post('/api/admin/images/{id:\d+}/cutout', [ImageApi::class, 'setCutout'], ['session', 'auth', 'sameOrigin', 'csrf']);

    // Admin content groups (stage 08).
    $r->get('/api/admin/content/groups/{id:[a-z0-9.]+}', [ContentApi::class, 'show'], ['session', 'auth']);
    $r->post('/api/admin/content/groups/{id:[a-z0-9.]+}', [ContentApi::class, 'save'], ['session', 'auth', 'sameOrigin', 'csrf']);

    // Admin products (stage 09).
    $r->get('/api/admin/products', [ProductApi::class, 'index'], ['session', 'auth']);
    $r->get('/api/admin/products/new', [ProductApi::class, 'blank'], ['session', 'auth']);
    $r->get('/api/admin/products/{id:\d+}', [ProductApi::class, 'show'], ['session', 'auth']);
    $r->get('/api/admin/products/{id:\d+}/duplicate', [ProductApi::class, 'duplicate'], ['session', 'auth']);
    $r->post('/api/admin/products', [ProductApi::class, 'create'], ['session', 'auth', 'sameOrigin', 'csrf', 'json:131072']);
    $r->post('/api/admin/products/{id:\d+}', [ProductApi::class, 'update'], ['session', 'auth', 'sameOrigin', 'csrf', 'json:131072']);
    $r->post('/api/admin/products/{id:\d+}/archive', [ProductApi::class, 'archive'], ['session', 'auth', 'sameOrigin', 'csrf', 'json:4096']);
    $r->post('/api/admin/products/{id:\d+}/restore', [ProductApi::class, 'restore'], ['session', 'auth', 'sameOrigin', 'csrf', 'json:4096']);
    $r->get('/api/admin/categories/options', [ProductApi::class, 'categoryOptions'], ['session', 'auth']);
    $r->get('/api/admin/categories', [CategoryApi::class, 'index'], ['session', 'auth']);
    $r->get('/api/admin/categories/new', [CategoryApi::class, 'blank'], ['session', 'auth']);
    $r->get('/api/admin/categories/{id:\d+}', [CategoryApi::class, 'show'], ['session', 'auth']);
    $r->post('/api/admin/categories', [CategoryApi::class, 'create'], ['session', 'auth', 'sameOrigin', 'csrf', 'json:65536']);
    $r->post('/api/admin/categories/{id:\d+}', [CategoryApi::class, 'update'], ['session', 'auth', 'sameOrigin', 'csrf', 'json:65536']);
    $r->post('/api/admin/categories/{id:\d+}/archive', [CategoryApi::class, 'archive'], ['session', 'auth', 'sameOrigin', 'csrf', 'json:4096']);
    $r->post('/api/admin/categories/{id:\d+}/restore', [CategoryApi::class, 'restore'], ['session', 'auth', 'sameOrigin', 'csrf', 'json:4096']);
    $r->post('/api/admin/categories/order', [CategoryApi::class, 'order'], ['session', 'auth', 'sameOrigin', 'csrf', 'json:8192']);
    $r->get('/api/admin/home', [HomeApi::class, 'show'], ['session', 'auth']);
    $r->post('/api/admin/home', [HomeApi::class, 'save'], ['session', 'auth', 'sameOrigin', 'csrf', 'json:65536']);
    $r->get('/api/admin/promotions', [PromotionApi::class, 'index'], ['session', 'auth']);

    // Admin orders (stage 10).
    $r->get('/api/admin/orders', [OrderAdminApi::class, 'index'], ['session', 'auth']);
    $r->get('/api/admin/orders/{id:\d+}', [OrderAdminApi::class, 'show'], ['session', 'auth']);
    $r->post('/api/admin/orders/{id:\d+}', [OrderAdminApi::class, 'update'], ['session', 'auth', 'sameOrigin', 'csrf', 'json:16384']);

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
