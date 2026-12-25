<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final class ManageController
{
    public function __construct(
        private View $view,
    ) {
    }

    public function show(Request $request): Response
    {
        $html = $this->view->render('admin/manage', [
            'documentTitle' => 'Админ · Управление на сайта – ' . brand_name(),
            'adminTemplate' => 'manage',
        ], 'layouts/admin-cms');

        return Response::html($html)->withHeader('Cache-Control', 'no-store');
    }
}
