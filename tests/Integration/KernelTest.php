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
