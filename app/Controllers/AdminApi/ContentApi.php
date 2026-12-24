<?php
declare(strict_types=1);

namespace App\Controllers\AdminApi;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Services\ContentEditor;

final class ContentApi
{
    public function __construct(
        private ContentEditor $editor,
        private Auth $auth,
    ) {
    }

    public function show(Request $request): Response
    {
        $id = (string) ($request->attributes['id'] ?? '');
        $data = $this->editor->getGroup($id);
        return Response::ok($data)->withHeader('Cache-Control', 'no-store');
    }

    public function save(Request $request): Response
    {
        $id = (string) ($request->attributes['id'] ?? '');
        $payload = $request->json();
        $adminId = $this->auth->id();
        if ($adminId === null) {
            // Auth middleware should have blocked this; keep a safe fallback.
            return Response::error('Нямате достъп. Влезте отново.', 401, 'auth');
        }
        $data = $this->editor->saveGroup($id, $payload, $adminId, $request->ip());
        return Response::ok($data)->withHeader('Cache-Control', 'no-store');
    }
}
