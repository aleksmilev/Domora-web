<?php
declare(strict_types=1);

namespace App\Controllers\Store;

use App\Core\Request;
use App\Core\Response;
use App\Services\StorePage;

final class PageController
{
    public function __construct(private StorePage $storePage)
    {
    }

    public function about(Request $request): Response
    {
        return $this->storePage->render('store/pages/about', [], [
            'title' => t_raw('about.title'),
            'description' => 'За Домора и каталога на мебели и матраци.',
            'pageId' => 'pg-info',
            'navActive' => null,
            'navCurrent' => true,
        ]);
    }
}
