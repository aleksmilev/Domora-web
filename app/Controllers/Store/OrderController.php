<?php
declare(strict_types=1);

namespace App\Controllers\Store;

use App\Core\Request;
use App\Core\Response;
use App\Services\StorePage;

final class OrderController
{
    public function __construct(private StorePage $storePage)
    {
    }

    public function show(Request $request): Response
    {
        return $this->storePage->render('store/order', [], [
            'title' => 'Завършване на поръчката',
            'description' => 'Прегледайте количката и изпратете поръчка без регистрация.',
            'robots' => 'noindex,nofollow',
            'pageId' => 'pg-order',
            'navActive' => null,
            'navCurrent' => false,
        ]);
    }
}
