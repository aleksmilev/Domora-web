<?php
declare(strict_types=1);

namespace App\Controllers\Store;

use App\Core\Request;
use App\Core\Response;
use App\Models\CatalogRepository;
use App\Services\StorePage;

final class ProductController
{
    public function __construct(
        private StorePage $storePage,
        private CatalogRepository $catalog,
    ) {
    }

    public function show(Request $request): Response
    {
        $slug = (string) ($request->attributes['slug'] ?? '');
        $product = $this->catalog->activeSnapshot()->productBySlug($slug);
        if ($product === null) {
            return $this->storePage->render('store/product', [], [
                'title' => 'Страницата не е намерена',
                'description' => '',
                'pageId' => 'pg-404',
                'navActive' => 'all',
                'navCurrent' => false,
                'status' => 404,
            ]);
        }

        $primarySlug = null;
        $snapshot = $this->catalog->activeSnapshot();
        $primaryId = $product['primaryCategoryId'] ?? null;
        if (is_int($primaryId)) {
            $categories = $snapshot->categories();
            if (isset($categories[$primaryId])) {
                $primarySlug = (string) $categories[$primaryId]['slug'];
            }
        }

        return $this->storePage->render('store/product', [
            'product' => $product,
        ], [
            'title' => (string) $product['name'],
            'description' => (string) ($product['info'] ?? ''),
            'pageId' => 'pg-product',
            'navActive' => $primarySlug,
            'navCurrent' => false,
        ]);
    }
}
