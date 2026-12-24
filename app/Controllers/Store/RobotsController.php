<?php
declare(strict_types=1);

namespace App\Controllers\Store;

use App\Core\Request;
use App\Core\Response;
use App\Services\Seo;

final class RobotsController
{
    public function __construct(private Seo $seo)
    {
    }

    public function show(Request $request): Response
    {
        if (config('env') === 'production') {
            $body = "User-agent: *\n"
                . "Disallow: /admin\n"
                . "Disallow: /api/\n"
                . "Disallow: /search\n"
                . "Disallow: /order\n"
                . 'Sitemap: ' . $this->seo->absolute('/sitemap.xml') . "\n";
        } else {
            $body = "User-agent: *\nDisallow: /\n";
        }

        return new Response($body, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
