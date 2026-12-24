<?php
declare(strict_types=1);

namespace App\Controllers\Store;

use App\Core\Clock;
use App\Core\Request;
use App\Core\Response;
use App\Models\CatalogRepository;
use App\Services\Listing;
use App\Services\StorePage;

final class CatalogController
{
    public function __construct(
        private StorePage $storePage,
        private CatalogRepository $catalog,
        private Clock $clock,
    ) {
    }

    public function categories(Request $request): Response
    {
        $snapshot = $this->catalog->activeSnapshot();
        $cards = [];
        foreach ($snapshot->categories() as $category) {
            $count = 0;
            $categoryId = (int) $category['id'];
            foreach ($snapshot->products() as $product) {
                if ($snapshot->inCategory($product, $categoryId)) {
                    $count++;
                }
            }
            $cards[] = [
                'category' => $category,
                'count' => $count,
            ];
        }

        return $this->storePage->render('store/categories', [
            'cards' => $cards,
        ], [
            'title' => t_raw('categories.heading'),
            'description' => 'Всички категории мебели и матраци.',
            'pageId' => 'pg-directory',
            'navActive' => 'all',
            'navCurrent' => true,
        ]);
    }

    public function category(Request $request): Response
    {
        $slug = (string) ($request->attributes['slug'] ?? '');
        $snapshot = $this->catalog->activeSnapshot();
        $category = $snapshot->categoryBySlug($slug);
        $listing = new Listing($snapshot, $this->clock->todaySofia());
        $items = [];
        if ($category !== null) {
            $categoryId = (int) $category['id'];
            foreach ($snapshot->products() as $product) {
                if (!$snapshot->inCategory($product, $categoryId)) {
                    continue;
                }
                $offer = $listing->offerFor($product);
                if ($offer === null) {
                    continue;
                }
                $items[] = ['product' => $product, 'offer' => $offer];
            }
        }

        return $this->storePage->render('store/listing', [
            'items' => $items,
        ], [
            'title' => $category !== null ? (string) $category['name'] : 'Категорията не е намерена',
            'description' => $category !== null ? (string) ($category['description'] ?? '') : '',
            'pageId' => 'pg-category',
            'navActive' => $slug !== '' ? $slug : 'all',
            'navCurrent' => true,
            'status' => $category !== null ? 200 : 404,
        ]);
    }
}
