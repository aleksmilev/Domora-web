<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Kernel;
use App\Core\NotFoundException;
use App\Core\Request;
use App\Core\Response;

final class EditorController
{
    public function show(Request $request): Response
    {
        $adminPath = $request->path();
        if ($adminPath === '/admin') {
            $inner = '/';
        } else {
            $inner = substr($adminPath, strlen('/admin'));
            if ($inner === false || $inner === '') {
                $inner = '/';
            } elseif ($inner[0] !== '/') {
                $inner = '/' . $inner;
            }
        }

        if ($this->isRefused($inner)) {
            throw new NotFoundException();
        }

        $innerRequest = $request->withPath($inner);
        unset($innerRequest->attributes['path']);
        $innerRequest->attributes['editMode'] = true;

        return Kernel::instance()->dispatchInternal($innerRequest);
    }

    private function isRefused(string $path): bool
    {
        if ($path === '/order' || str_starts_with($path, '/order/')) {
            return true;
        }
        if (str_starts_with($path, '/api/') || $path === '/api') {
            return true;
        }
        if (str_starts_with($path, '/assets/') || $path === '/assets') {
            return true;
        }
        if (str_starts_with($path, '/uploads/') || $path === '/uploads') {
            return true;
        }
        if (str_starts_with($path, '/admin')) {
            return true;
        }
        return false;
    }
}
