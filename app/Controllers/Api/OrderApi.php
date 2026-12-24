<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Services\OrderPlacement;

final class OrderApi
{
    public function __construct(private OrderPlacement $placement)
    {
    }

    public function create(Request $request): Response
    {
        $result = $this->placement->place($request->json(), $request->ip());
        return Response::ok(['reference' => $result['reference']])
            ->withHeader('Cache-Control', 'no-store');
    }
}
