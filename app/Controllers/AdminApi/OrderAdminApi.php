<?php
declare(strict_types=1);

namespace App\Controllers\AdminApi;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\UnauthorizedException;
use App\Services\OrderAdmin;

final class OrderAdminApi
{
    public function __construct(
        private OrderAdmin $orders,
        private Auth $auth,
    ) {
    }

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', 'placed');
        $q = (string) $request->query('q', '');
        $from = (string) $request->query('from', '');
        $to = (string) $request->query('to', '');
        $pageRaw = $request->query('page', '1');
        $page = is_numeric($pageRaw) ? (int) $pageRaw : 1;

        return Response::ok($this->orders->list($status, $q, $from, $to, $page))
            ->withHeader('Cache-Control', 'no-store');
    }

    public function show(Request $request): Response
    {
        $id = (int) ($request->attributes['id'] ?? 0);
        return Response::ok($this->orders->detail($id))
            ->withHeader('Cache-Control', 'no-store');
    }

    public function update(Request $request): Response
    {
        $id = (int) ($request->attributes['id'] ?? 0);
        $adminId = $this->requireAdminId();
        $data = $this->orders->update($id, $request->json(), $adminId, $request->ip());
        return Response::ok($data)->withHeader('Cache-Control', 'no-store');
    }

    private function requireAdminId(): int
    {
        $adminId = $this->auth->id();
        if ($adminId === null) {
            throw new UnauthorizedException('Нямате достъп. Влезте отново.');
        }
        return $adminId;
    }
}
