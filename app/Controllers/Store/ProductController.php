<?php
declare(strict_types=1);

namespace App\Controllers\Store;

use App\Core\Clock;
use App\Core\Request;
use App\Core\Response;
use App\Models\CatalogRepository;
use App\Services\ProductView;
use App\Services\Seo;
use App\Services\StorePage;

final class ProductController
{
    public function __construct(
        private StorePage $storePage,
        private CatalogRepository $catalog,
        private Clock $clock,
        private Seo $seo,
    ) {
    }

    public function show(Request $request): Response
    {
        $slug = (string) ($request->attributes['slug'] ?? '');
        $snapshot = $this->catalog->activeSnapshot();
        $product = $snapshot->productBySlug($slug);
        if ($product === null) {
            return $this->storePage->render('store/product-missing', [], [
                'title' => 'Продуктът не е намерен',
                'description' => 'Разгледайте останалите модели или опитайте с търсене.',
                'pageId' => 'pg-product',
                'navActive' => 'all',
                'navCurrent' => false,
                'status' => 404,
            ]);
        }

        $sizeParam = $request->query('size');
        $requestedSize = is_string($sizeParam) && $sizeParam !== '' ? $sizeParam : null;
        $view = ProductView::build(
            $snapshot,
            $this->catalog,
            $product,
            $requestedSize,
            $this->clock->todaySofia()
        );

        $primarySlug = null;
        $primaryName = null;
        $primaryId = $product['primaryCategoryId'] ?? null;
        if (is_int($primaryId)) {
            $categories = $snapshot->categories();
            if (isset($categories[$primaryId])) {
                $primarySlug = (string) $categories[$primaryId]['slug'];
                $primaryName = (string) $categories[$primaryId]['name'];
            }
        }

        $info = (string) ($product['info'] ?? '');
        $description = $info !== ''
            ? $info
            : mb_substr((string) ($product['description'] ?? ''), 0, 160, 'UTF-8');

        return $this->storePage->render('store/product', [
            'view' => $view,
            'primarySlug' => $primarySlug,
            'primaryName' => $primaryName,
            'editProductId' => (int) $product['id'],
        ], [
            'title' => (string) $product['name'],
            'description' => $description,
            'pageId' => 'pg-product',
            'navActive' => $primarySlug,
            'navCurrent' => false,
            'canonicalPath' => '/product/' . (string) $product['slug'],
            'ogType' => 'product',
            'ogImage' => $view['gallery'][0] ?? ($product['image'] ?? null),
            'jsonLd' => [$this->seo->product($view, $primaryName)],
        ]);
    }
}
