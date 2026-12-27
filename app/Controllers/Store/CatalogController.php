<?php
declare(strict_types=1);

namespace App\Controllers\Store;

use App\Core\Clock;
use App\Core\Request;
use App\Core\Response;
use App\Models\CatalogRepository;
use App\Services\Listing;
use App\Services\ListingQuery;
use App\Services\ListingResult;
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
                if ($snapshot->inCategory($product, $categoryId) && $snapshot->displayVariants($product) !== []) {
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
            'canonicalPath' => '/categories',
        ]);
    }

    public function category(Request $request): Response
    {
        $key = (string) ($request->attributes['slug'] ?? '');
        $snapshot = $this->catalog->activeSnapshot();
        if (preg_match('/^\d{9}$/', $key) === 1) {
            $category = $snapshot->categoryByPublicId((int) $key);
            // Unknown id: keep a slug that cannot exist so the listing renders its 404.
            $slug = $category !== null ? (string) $category['slug'] : '-' . $key;
        } else {
            $legacy = $snapshot->categoryBySlug($key);
            if ($legacy !== null) {
                $query = [];
                foreach ($request->queryAll() as $k => $v) {
                    if (is_array($v)) {
                        $v = implode(',', array_filter($v, 'is_string'));
                    }
                    if (is_string($k) && is_string($v) && $v !== '') {
                        $query[$k] = $v;
                    }
                }
                return Response::redirect(url(category_path($legacy), $query), 301);
            }
            $slug = $key;
        }
        $query = ListingQuery::fromQuery($request->queryAll(), 'category', $slug);
        return $this->renderListing($request, $query, $slug);
    }

    public function promotions(Request $request): Response
    {
        $query = ListingQuery::fromQuery($request->queryAll(), 'offers', null);
        return $this->renderListing($request, $query, 'offers');
    }

    public function search(Request $request): Response
    {
        $rawQ = $request->query('q');
        $q = is_string($rawQ) ? trim($rawQ) : '';
        if ($q === '') {
            return Response::redirect(url('/categories'), 302);
        }
        $query = ListingQuery::fromQuery($request->queryAll(), 'search', null);
        return $this->renderListing($request, $query, null);
    }

    private function renderListing(Request $request, ListingQuery $query, ?string $navActive): Response
    {
        $snapshot = $this->catalog->activeSnapshot();
        $listing = new Listing($snapshot, $this->clock->todaySofia());
        $result = $listing->build($query);

        $formPath = match ($query->mode) {
            'search' => '/search',
            'offers' => '/promotions',
            default => $query->categorySlug !== null
                && ($pathCat = $snapshot->categoryBySlug($query->categorySlug)) !== null
                ? category_path($pathCat)
                : '/categories',
        };
        $formAction = url($formPath);

        $categoryId = null;
        if ($query->mode === 'category' && $query->categorySlug !== null) {
            $cat = $snapshot->categoryBySlug($query->categorySlug);
            if ($cat !== null) {
                $categoryId = (int) $cat['id'];
            }
        }

        $filtered = $this->hasFilterOrSortParams($request);
        // Canonical is always the clean listing URL; search pages have none.
        $canonicalPath = $query->mode === 'search' || $result->notFound ? null : $formPath;
        $canonicalQuery = $query->mode === 'offers' && $query->group !== null
            ? ['group' => $query->group]
            : [];
        if ($result->page > 1) {
            $canonicalQuery['page'] = (string) $result->page;
        }
        $ogImage = null;
        if ($query->mode === 'category' && $query->categorySlug !== null) {
            $image = $snapshot->categoryBySlug($query->categorySlug)['image'] ?? null;
            $ogImage = is_array($image) ? $image : null;
        }

        return $this->storePage->render('store/listing', [
            'result' => $result,
            'query' => $query,
            'formAction' => $formAction,
            'categoryId' => $categoryId,
            'allSizes' => $snapshot->allSizes(),
        ], [
            'title' => $result->title,
            'description' => $result->contextText,
            'pageId' => 'pg-category',
            'navActive' => $navActive,
            'navCurrent' => true,
            'canonicalPath' => $canonicalPath,
            'canonicalQuery' => $canonicalQuery,
            'ogImage' => $ogImage,
            'robots' => $filtered || $query->mode === 'search' ? 'noindex,follow' : null,
            'status' => $result->notFound ? 404 : 200,
        ]);
    }

    private function hasFilterOrSortParams(Request $request): bool
    {
        $query = $request->queryAll();
        foreach (['size', 'type', 'firmness', 'height', 'stock', 'min', 'max'] as $key) {
            if (!array_key_exists($key, $query)) {
                continue;
            }
            $value = $query[$key];
            if (is_array($value) && $value !== []) {
                return true;
            }
            if (is_string($value) && trim($value) !== '') {
                return true;
            }
        }
        if (array_key_exists('sort', $query)) {
            $sort = $query['sort'];
            if ($sort !== null && $sort !== '' && (string) $sort !== '0') {
                return true;
            }
        }
        return false;
    }
}
