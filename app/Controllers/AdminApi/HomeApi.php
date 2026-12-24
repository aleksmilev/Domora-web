<?php
declare(strict_types=1);

namespace App\Controllers\AdminApi;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\UnauthorizedException;
use App\Services\HomeEditor;

final class HomeApi
{
    public function __construct(
        private HomeEditor $editor,
        private Auth $auth,
    ) {
    }

    public function show(Request $request): Response
    {
        return Response::ok($this->editor->load())
            ->withHeader('Cache-Control', 'no-store');
    }

    public function save(Request $request): Response
    {
        $adminId = $this->auth->id();
        if ($adminId === null) {
            throw new UnauthorizedException('Нямате достъп. Влезте отново.');
        }
        $result = $this->editor->save($request->json(), $adminId);
        return Response::ok($result)->withHeader('Cache-Control', 'no-store');
    }
}
