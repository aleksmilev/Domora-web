<?php
declare(strict_types=1);

namespace App\Controllers\Store;

use App\Core\NotFoundException;
use App\Models\CatalogRepository;
use App\Core\Request;
use App\Core\Response;

final class LegacyRedirectController
{
    public function __construct(private CatalogRepository $catalog)
    {
    }

    public function home(Request $request): Response
    {
        return Response::redirect('/', 301);
    }

    public function categories(Request $request): Response
    {
        return Response::redirect('/categories', 301);
    }

    public function category(Request $request): Response
    {
        $q = $request->query('q');
        if (is_string($q) && trim($q) !== '') {
            return Response::redirect(
                url('/search', $this->forwardQuery($request, ['category'])),
                301
            );
        }

        $category = $request->query('category');
        $category = is_string($category) ? trim($category) : '';
        if ($category === '') {
            $category = 'mattresses';
        }

        if ($category === 'offers') {
            $query = $this->forwardQuery($request, ['category']);
            return Response::redirect(url('/promotions', $query), 301);
        }

        $found = $this->catalog->activeSnapshot()->categoryBySlug($category);
        $path = $found !== null ? category_path($found) : '/category/' . rawurlencode($category);
        return Response::redirect(
            url($path, $this->forwardQuery($request, ['category'])),
            301
        );
    }

    public function product(Request $request): Response
    {
        $slug = $request->query('product');
        $slug = is_string($slug) ? trim($slug) : '';
        if ($slug === '') {
            $slug = 'pocket';
        }

        $query = [];
        $size = $request->query('size');
        if (is_string($size) && $size !== '') {
            $query['size'] = $size;
        }

        $found = $this->catalog->activeSnapshot()->productBySlug($slug);
        $path = $found !== null ? product_path($found) : '/product/' . rawurlencode($slug);
        return Response::redirect(url($path, $query), 301);
    }

    public function info(Request $request): Response
    {
        $page = basename($request->path(), '.html');
        $allowed = [
            'about', 'stores', 'delivery', 'payments',
            'installments', 'returns', 'terms', 'privacy',
        ];
        if (!in_array($page, $allowed, true)) {
            throw new NotFoundException();
        }
        return Response::redirect('/' . $page, 301);
    }

    public function notFound(Request $request): Response
    {
        throw new NotFoundException();
    }

    public function order(Request $request): Response
    {
        return Response::redirect('/order', 301);
    }

    /**
     * @param list<string> $exclude
     * @return array<string, string>
     */
    private function forwardQuery(Request $request, array $exclude = []): array
    {
        $out = [];
        foreach ($request->queryAll() as $key => $value) {
            if (!is_string($key) || in_array($key, $exclude, true)) {
                continue;
            }
            if (is_array($value)) {
                $parts = [];
                foreach ($value as $item) {
                    if (is_string($item) && $item !== '') {
                        $parts[] = $item;
                    }
                }
                if ($parts === []) {
                    continue;
                }
                $out[$key] = implode(',', $parts);
                continue;
            }
            if ($value === null) {
                continue;
            }
            $string = trim((string) $value);
            if ($string === '') {
                continue;
            }
            $out[$key] = $string;
        }
        return $out;
    }
}
