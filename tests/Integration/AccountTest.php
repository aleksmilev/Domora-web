<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Kernel;
use App\Core\Passwords;
use App\Core\Response;
use App\Core\Session;
use App\Models\AdminUserRepository;
use App\Testing\HttpTestCase;

final class AccountTest extends HttpTestCase
{
    private AdminUserRepository $users;
    private string $password = 'correct-horse-battery';

    public function setUp(): void
    {
        parent::setUp();
        Config::instance()->set('env', 'test');

        $this->users = Kernel::instance()->container()->get(AdminUserRepository::class);

        $router = Kernel::instance()->router();
        $router->get('/admin/_me', static function (): Response {
            /** @var Auth $auth */
            $auth = Kernel::instance()->container()->get(Auth::class);
            $id = $auth->id();
            return Response::html($id === null ? '' : (string) $id);
        }, ['session', 'auth']);
        $router->get('/admin/', static fn (): Response => Response::html('admin-home'), ['session', 'auth']);
    }

    public function testChangePasswordWrongCurrent(): void
    {
        $this->clock('2026-06-15T12:00:00Z');
        $this->createAndLogin('admin@example.test');

        $response = $this->postAccountPassword('wrong-current-pw', 'new-password-here', 'new-password-here');
        $response->assertStatus(422);
        $this->assertStringContains('Текущата парола е грешна.', $response->body());
        $this->get('/admin/_me')->assertStatus(200);
    }

    public function testChangePasswordSuccessKeepsThisSession(): void
    {
        $this->clock('2026-06-15T12:00:00Z');
        $userId = $this->createAndLogin('admin@example.test');

        /** @var Session $session */
        $session = Kernel::instance()->container()->get(Session::class);
        $oldPwdAt = $session->get('pwd_at');
        $this->assertTrue(is_string($oldPwdAt) && $oldPwdAt !== '');

        $this->clock('2026-06-15T12:00:01Z');
        $this->users = Kernel::instance()->container()->get(AdminUserRepository::class);

        $response = $this->postAccountPassword($this->password, 'brand-new-password', 'brand-new-password');
        $response->assertStatus(200);
        $this->assertStringContains('Паролата е сменена.', $response->body());

        $this->get('/admin/_me')->assertStatus(200)->assertSee((string) $userId);

        $session->set('pwd_at', $oldPwdAt);
        /** @var Auth $auth */
        $auth = Kernel::instance()->container()->get(Auth::class);
        $auth->clearMemo();
        $this->get('/admin/_me')->assertRedirect('/admin/portal?next=%2Fadmin%2F_me');
    }

    private function createAndLogin(string $email): int
    {
        $id = $this->users->create($email, 'Админ', Passwords::hash($this->password));
        $this->postPortal($email, $this->password)->assertRedirect('/admin/');
        return $id;
    }

    private function postAccountPassword(string $current, string $new, string $repeat): \App\Testing\TestResponse
    {
        $this->get('/admin/account');
        return $this->post('/admin/account/password', [
            '_csrf' => $this->csrfToken(),
            'current_password' => $current,
            'new_password' => $new,
            'new_password_confirm' => $repeat,
        ], $this->originHeaders());
    }

    private function postPortal(string $email, string $password): \App\Testing\TestResponse
    {
        $this->get('/admin/portal');
        return $this->post('/admin/portal', [
            '_csrf' => $this->csrfToken(),
            'email' => $email,
            'password' => $password,
        ], $this->originHeaders());
    }

    private function csrfToken(): string
    {
        /** @var Session $session */
        $session = Kernel::instance()->container()->get(Session::class);
        $session->start();
        return Csrf::token($session);
    }

    /** @return array<string, string> */
    private function originHeaders(): array
    {
        $parts = parse_url((string) config('app_url'));
        $origin = strtolower($parts['scheme'] ?? 'http') . '://' . strtolower($parts['host'] ?? 'localhost');
        if (isset($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }
        return ['Origin' => $origin];
    }
}
