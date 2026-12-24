<?php
declare(strict_types=1);

namespace App\Controllers\AdminApi;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\UnauthorizedException;
use App\Services\CategoryEditor;

final class CategoryApi
{
    public function __construct(
        private CategoryEditor $editor,
        private Auth $auth,
    ) {
    }

    public function index(Request $request): Response
    {
        return Response::ok($this->editor->list())
            ->withHeader('Cache-Control', 'no-store');
    }

    public function blank(Request $request): Response
    {
        return Response::ok($this->editor->blank())
            ->withHeader('Cache-Control', 'no-store');
    }

    public function show(Request $request): Response
    {
        $id = (int) ($request->attributes['id'] ?? 0);
        return Response::ok($this->editor->load($id))
            ->withHeader('Cache-Control', 'no-store');
    }

    public function create(Request $request): Response
    {
        $result = $this->editor->save(null, $request->json(), $this->requireAdminId());
        return Response::ok($result)->withHeader('Cache-Control', 'no-store');
    }

    public function update(Request $request): Response
    {
        $id = (int) ($request->attributes['id'] ?? 0);
        $result = $this->editor->save($id, $request->json(), $this->requireAdminId());
        return Response::ok($result)->withHeader('Cache-Control', 'no-store');
    }

    public function archive(Request $request): Response
    {
        $id = (int) ($request->attributes['id'] ?? 0);
        $this->editor->setArchived($id, true, $this->requireAdminId());
        return Response::ok([])->withHeader('Cache-Control', 'no-store');
    }

    public function restore(Request $request): Response
    {
        $id = (int) ($request->attributes['id'] ?? 0);
        $this->editor->setArchived($id, false, $this->requireAdminId());
        return Response::ok([])->withHeader('Cache-Control', 'no-store');
    }

    public function order(Request $request): Response
    {
        $body = $request->json();
        $ids = $body['ids'] ?? [];
        if (!is_array($ids)) {
            $ids = [];
        }
        $this->editor->reorder($ids, $this->requireAdminId());
        return Response::ok([])->withHeader('Cache-Control', 'no-store');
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
