<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\Csrf;
use App\Core\Kernel;
use App\Core\Response;
use App\Core\Session;
use App\Testing\HttpTestCase;

final class SessionCsrfTest extends HttpTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        Config::instance()->set('env', 'test');

        $router = Kernel::instance()->router();
        $router->get('/admin/_t', static function (): Response {
            return Response::html(csrf_token());
        }, ['session']);
        $router->post('/admin/_t', static function (): Response {
            return Response::html('ok');
        }, ['session', 'csrf']);
    }

    public function testTokenStableWithinSession(): void
    {
        /** @var Session $session */
        $session = Kernel::instance()->container()->get(Session::class);
        $session->start();

        $first = Csrf::token($session);
        $second = Csrf::token($session);

        $this->assertSame(64, strlen($first));
        $this->assertSame(1, preg_match('/^[0-9a-f]{64}$/', $first));
        $this->assertSame($first, $second);
    }

    public function testCsrfRejectsMissingToken(): void
    {
        $this->get('/admin/_t')->assertStatus(200);

        /** @var Session $session */
        $session = Kernel::instance()->container()->get(Session::class);
        $token = Csrf::token($session);

        $this->post('/admin/_t')->assertStatus(403);

        $this->post('/admin/_t', [], ['X-CSRF-Token' => $token])->assertStatus(200);

        $this->post('/admin/_t', ['_csrf' => $token])->assertStatus(200);
    }

    public function testRegenerateKeepsData(): void
    {
        /** @var Session $session */
        $session = Kernel::instance()->container()->get(Session::class);
        $session->start();
        $session->set('flag', 'kept');
        $beforeId = $session->id();

        $session->regenerate();

        $this->assertSame('kept', $session->get('flag'));
        $this->assertTrue($beforeId !== $session->id(), 'Session id should change after regenerate');
    }
}
