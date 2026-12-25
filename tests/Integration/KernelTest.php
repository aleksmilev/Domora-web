<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\Kernel;
use App\Core\Response;
use App\Testing\HttpTestCase;

final class KernelTest extends HttpTestCase
{
    public function testUnknownPathIs404Html(): void
    {
        $response = $this->get('/nope');
        $response->assertStatus(404);
        $response->assertSee('Страницата не е намерена');
    }

    public function testUnknownApiPathIs404Json(): void
    {
        $response = $this->get('/api/nope');
        $response->assertStatus(404);
        $this->assertSame('not_found', $response->json()['code'] ?? null);
    }

    public function testTrailingSlashRedirects(): void
    {
        $response = $this->get('/categories/?a=1');
        $response->assertStatus(301);
        $response->assertHeader('Location', '/categories?a=1');
    }

    public function testTrailingSlashRedirectNeverLeavesTheSite(): void
    {
        foreach (['//evil.example/', '/%2Fevil.example/', '///evil.example//'] as $path) {
            // Built from the raw path: the HTTP test helper would parse "//host/" as a URL.
            $response = Kernel::instance()->handle(new \App\Core\Request('GET', $path));
            $this->assertSame(301, $response->status());
            $location = (string) ($response->headers()['Location'] ?? '');
            $this->assertTrue(
                str_starts_with($location, '/') && !str_starts_with($location, '//'),
                'Location must stay on this site, got ' . $location
            );
        }
    }

    public function testDeprecationDoesNotBecomeAnException(): void
    {
        ini_set('log_errors', '0');
        ini_set('display_errors', '0');
        $before = error_reporting(E_ALL);
        try {
            trigger_error('future PHP deprecation', E_USER_DEPRECATED);
        } finally {
            error_reporting($before);
        }
        $this->assertTrue(true);
    }

    public function testWarningBecomes500(): void
    {
        Kernel::instance()->router()->get('/_boom', static function (): Response {
            $a = [];
            return Response::html((string) $a['x']);
        });

        $response = $this->get('/_boom');
        $response->assertStatus(500);

        $logFile = config('paths.storage') . '/logs/app-' . gmdate('Y-m-d') . '.log';
        $this->assertTrue(is_file($logFile), 'expected log file ' . $logFile);
        $this->assertStringContains('"level":"error"', (string) file_get_contents($logFile));
    }

    public function testDebugPageHidesConfig(): void
    {
        Config::instance()->set('debug', true);
        Config::instance()->set('db.pass', 'SECRET123');

        Kernel::instance()->router()->get('/_boom_debug', static function (): Response {
            $a = [];
            return Response::html((string) $a['x']);
        });

        $response = $this->get('/_boom_debug');
        $response->assertStatus(500);
        $response->assertDontSee('SECRET123');
    }
}
