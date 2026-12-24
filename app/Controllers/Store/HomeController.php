<?php
declare(strict_types=1);

namespace App\Controllers\Store;

use App\Core\Request;
use App\Core\Response;
use App\Services\StorePage;

final class HomeController
{
    public function __construct(private StorePage $storePage)
    {
    }

    public function index(Request $request): Response
    {
        return $this->storePage->render('store/home', [], [
            'title' => '',
            'description' => 'Разгледайте матраци, мебели за спалня, дневна и трапезария. Категории, продуктови размери, предложения и информация за магазините.',
            'pageId' => 'pg-home',
            'navActive' => 'home',
            'navCurrent' => true,
        ]);
    }
}
