<?php
declare(strict_types=1);

namespace App\Controllers\AdminApi;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\UnauthorizedException;
use App\Models\ProductRepository;
use App\Services\ProductEditor;

final class ProductApi
{
    public function __construct(
        private ProductEditor $editor,
        private ProductRepository $products,
        private Auth $auth,
    ) {
    }

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', 'active');
        if (!in_array($status, ['active', 'archived', 'all'], true)) {
            $status = 'active';
        }
        $q = (string) $request->query('q', '');
        $all = $this->products->list($status, $q);
        $total = count($all);
        $pageSize = max(1, (int) config('admin.products_page_size', 20));
        $pageCount = max(1, (int) ceil($total / $pageSize));
        $pageRaw = $request->query('page', '1');
        $page = is_numeric($pageRaw) ? max(1, min($pageCount, (int) $pageRaw)) : 1;
        return Response::ok([
            'items' => array_slice($all, ($page - 1) * $pageSize, $pageSize),
            'count' => $total,
            'page' => $page,
            'pageSize' => $pageSize,
        ])->withHeader('Cache-Control', 'no-store');
    }

    public function blank(Request $request): Response
    {
        $raw = $request->query('categoryId');
        $categoryId = null;
        if ($raw !== null && $raw !== '' && ctype_digit((string) $raw)) {
            $categoryId = (int) $raw;
        }
        return Response::ok($this->editor->blank($categoryId))
            ->withHeader('Cache-Control', 'no-store');
    }

    public function show(Request $request): Response
    {
        $id = (int) ($request->attributes['id'] ?? 0);
        return Response::ok($this->editor->load($id))
            ->withHeader('Cache-Control', 'no-store');
    }

    public function duplicate(Request $request): Response
    {
        $id = (int) ($request->attributes['id'] ?? 0);
        return Response::ok($this->editor->duplicateDraft($id))
            ->withHeader('Cache-Control', 'no-store');
    }

    public function create(Request $request): Response
    {
        $adminId = $this->requireAdminId();
        $result = $this->editor->save(null, $request->json(), $adminId);
        return Response::ok([
            'id' => $result['id'],
            'slug' => $result['slug'],
            'publicId' => $result['publicId'],
            'updatedAt' => $result['updatedAt'],
            'url' => '/product/' . $result['publicId'],
        ])->withHeader('Cache-Control', 'no-store');
    }

    public function update(Request $request): Response
    {
        $adminId = $this->requireAdminId();
        $id = (int) ($request->attributes['id'] ?? 0);
        $result = $this->editor->save($id, $request->json(), $adminId);
        return Response::ok([
            'id' => $result['id'],
            'slug' => $result['slug'],
            'publicId' => $result['publicId'],
            'updatedAt' => $result['updatedAt'],
            'url' => '/product/' . $result['publicId'],
        ])->withHeader('Cache-Control', 'no-store');
    }

    public function archive(Request $request): Response
    {
        $adminId = $this->requireAdminId();
        $id = (int) ($request->attributes['id'] ?? 0);
        $this->editor->setArchived($id, true, $adminId);
        return Response::ok([])->withHeader('Cache-Control', 'no-store');
    }

    public function restore(Request $request): Response
    {
        $adminId = $this->requireAdminId();
        $id = (int) ($request->attributes['id'] ?? 0);
        $this->editor->setArchived($id, false, $adminId);
        return Response::ok([])->withHeader('Cache-Control', 'no-store');
    }

    public function categoryOptions(Request $request): Response
    {
        return Response::ok($this->editor->categoryOptions())
            ->withHeader('Cache-Control', 'no-store');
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
