<?php
declare(strict_types=1);

namespace App\Controllers\Store;

use App\Core\Request;
use App\Core\Response;
use App\Models\CatalogRepository;
use App\Services\Seo;

final class SitemapController
{
    private const INFO_PAGES = ['about', 'stores', 'delivery', 'payments', 'installments', 'returns', 'terms', 'privacy'];

    public function __construct(
        private CatalogRepository $catalog,
        private Seo $seo,
    ) {
    }

    public function show(Request $request): Response
    {
        $snapshot = $this->catalog->activeSnapshot();

        /** @var list<array{path: string, lastmod: ?string}> $entries */
        $entries = [
            ['path' => '/', 'lastmod' => null],
            ['path' => '/categories', 'lastmod' => null],
            ['path' => '/promotions', 'lastmod' => null],
        ];
        foreach ($snapshot->categories() as $category) {
            $entries[] = ['path' => '/category/' . $category['slug'], 'lastmod' => null];
        }
        foreach ($snapshot->products() as $product) {
            $entries[] = [
                'path' => '/product/' . $product['slug'],
                'lastmod' => substr((string) ($product['updatedAt'] ?? ''), 0, 10) ?: null,
            ];
        }
        foreach (self::INFO_PAGES as $page) {
            $entries[] = ['path' => '/' . $page, 'lastmod' => null];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($entries as $entry) {
            $xml .= '  <url><loc>' . self::xml($this->seo->absolute($entry['path'])) . '</loc>';
            if ($entry['lastmod'] !== null) {
                $xml .= '<lastmod>' . self::xml($entry['lastmod']) . '</lastmod>';
            }
            $xml .= "</url>\n";
        }
        $xml .= "</urlset>\n";

        return new Response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    private static function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
