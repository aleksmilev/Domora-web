<?php
declare(strict_types=1);

namespace App\Controllers\Store;

use App\Core\NotFoundException;
use App\Core\Request;
use App\Core\Response;
use App\Services\StorePage;

final class PageController
{
    private const PAGES = [
        'about',
        'stores',
        'delivery',
        'payments',
        'installments',
        'returns',
        'terms',
        'privacy',
    ];

    public function __construct(private StorePage $storePage)
    {
    }

    public function show(Request $request): Response
    {
        $name = ltrim($request->path(), '/');
        if (!in_array($name, self::PAGES, true)) {
            throw new NotFoundException();
        }

        $defPath = APP_ROOT . '/app/Content/pages/' . $name . '.php';
        if (!is_file($defPath)) {
            throw new NotFoundException();
        }
        /** @var array{title: string, metaDescription: string, lead: ?string, sections: list<array<string, mixed>>} $page */
        $page = require $defPath;

        $template = $name === 'stores' ? 'store/pages/stores' : 'store/pages/info';

        return $this->storePage->render($template, [
            'page' => $page,
            'current' => $name,
        ], [
            'title' => t_raw((string) $page['title']),
            'description' => (string) ($page['metaDescription'] ?? ''),
            'pageId' => 'pg-info',
            'navActive' => null,
            'navCurrent' => true,
            'canonicalPath' => '/' . $name,
            'organization' => $name === 'stores',
        ]);
    }
}
