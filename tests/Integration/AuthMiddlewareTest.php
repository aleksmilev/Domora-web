<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Kernel;
use App\Core\Passwords;
use App\Core\Response;
use App\Core\Session;
use App\Models\AdminUserRepository;
use App\Testing\HttpTestCase;

final class AuthMiddlewareTest extends HttpTestCase
{
    private AdminUserRepository $users;

    public function setUp(): void
    {
        parent::setUp();
        Config::instance()->set('env', 'test');

        $this->users = new AdminUserRepository($this->db(), Kernel::instance()->container()->get(\App\Core\Clock::class));
        Kernel::instance()->container()->set(
            AdminUserRepository::class,
            fn () => $this->users
        );

        $router = Kernel::instance()->router();
        $router->get('/admin/_me', static function (): Response {
            /** @var Auth $auth */
            $auth = Kernel::instance()->container()->get(Auth::class);
            $id = $auth->id();
            return Response::html($id === null ? '' : (string) $id);
        }, ['session', 'auth']);
        $router->get('/api/admin/_me', static function (): Response {
            /** @var Auth $auth */
            $auth = Kernel::instance()->container()->get(Auth::class);
            return Response::ok(['id' => $auth->id()]);
        }, ['session', 'auth']);
    }

    public function testGuestHtmlRedirectsToPortal(): void
    {
        $this->get('/admin/_me?x=1')->assertRedirect('/admin/portal?next=%2Fadmin%2F_me%3Fx%3D1');
    }

    public function testGuestApiIs401(): void
    {
        $response = $this->get('/api/admin/_me');
        $response->assertStatus(401);
        $this->assertSame('auth', $response->json()['code'] ?? null);
        $this->assertStringContains('достъп', (string) ($response->json()['error'] ?? ''));
    }

    public function testIdleTimeout(): void
    {
        $userId = $this->createUser();
        $this->clock('2026-01-01T10:00:00Z');
        $this->users = Kernel::instance()->container()->get(AdminUserRepository::class);
        $this->loginUser($userId);

        $this->get('/admin/_me')->assertStatus(200)->assertSee((string) $userId);

        $this->clock('2026-01-01T12:00:01Z'); // 2h + 1s
        $this->get('/admin/_me')->assertRedirect('/admin/portal?next=%2Fadmin%2F_me');
    }

    public function testAbsoluteTimeout(): void
    {
        $userId = $this->createUser();
        $this->clock('2026-01-01T00:00:00Z');
        $this->users = Kernel::instance()->container()->get(AdminUserRepository::class);
        $this->loginUser($userId);

        // Keep activity every hour for 12 hours.
        for ($h = 1; $h <= 12; $h++) {
            $this->clock(sprintf('2026-01-01T%02d:00:00Z', $h));
            $this->get('/admin/_me')->assertStatus(200);
        }

        $this->clock('2026-01-01T12:00:01Z'); // 12h + 1s from login
        $this->get('/admin/_me')->assertRedirect('/admin/portal?next=%2Fadmin%2F_me');
    }

    public function testPasswordChangeKillsOtherSessions(): void
    {
        $userId = $this->createUser();
        $this->clock('2026-01-01T10:00:00Z');
        $this->users = Kernel::instance()->container()->get(AdminUserRepository::class);
        $this->loginUser($userId);
        $this->get('/admin/_me')->assertStatus(200);

        // Advance the clock so password_changed_at differs from the session value.
        $this->clock('2026-01-01T10:00:01Z');
        $this->users = Kernel::instance()->container()->get(AdminUserRepository::class);
        $this->users->updatePassword($userId, Passwords::hash('brand-new-password-1'));

        $this->get('/admin/_me')->assertRedirect('/admin/portal?next=%2Fadmin%2F_me');
    }

    public function testInactiveUserLoggedOut(): void
    {
        $userId = $this->createUser();
        $this->clock('2026-01-01T10:00:00Z');
        $this->users = Kernel::instance()->container()->get(AdminUserRepository::class);
        $this->loginUser($userId);
        $this->get('/admin/_me')->assertStatus(200);

        $this->users->setActive($userId, false);

        $this->get('/admin/_me')->assertRedirect('/admin/portal?next=%2Fadmin%2F_me');
    }

    private function createUser(string $email = 'admin@example.test'): int
    {
        return $this->users->create(
            $email,
            'Админ',
            Passwords::hash('correct-horse-battery')
        );
    }

    private function loginUser(int $userId): void
    {
        $user = $this->users->find($userId);
        $this->assertTrue($user !== null);

        /** @var Session $session */
        $session = Kernel::instance()->container()->get(Session::class);
        $session->start();

        /** @var Auth $auth */
        $auth = Kernel::instance()->container()->get(Auth::class);
        $auth->login($user, '127.0.0.1');
    }
}
