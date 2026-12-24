<?php
declare(strict_types=1);

namespace App\Controllers\AdminApi;

use App\Core\Request;
use App\Core\Response;
use App\Services\PromotionLister;

final class PromotionApi
{
    public function __construct(
        private PromotionLister $lister,
    ) {
    }

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', 'all');
        $q = (string) $request->query('q', '');
        return Response::ok($this->lister->list($status, $q))
            ->withHeader('Cache-Control', 'no-store');
    }
}
