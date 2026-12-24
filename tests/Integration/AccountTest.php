<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Crypto;
use App\Core\Csrf;
use App\Core\Kernel;
use App\Core\Passwords;
use App\Core\RecoveryCodes;
use App\Core\Response;
use App\Core\Session;
use App\Core\Totp;
use App\Models\AdminUserRepository;
use App\Testing\HttpTestCase;

final class AccountTest extends HttpTestCase
{
    private AdminUserRepository $users;
    private string $password = 'correct-horse-battery';
    private string $totpSecret = '';

    /** @var list<string> */
    private array $recoveryPlain = [];

    public function setUp(): void
    {
        parent::setUp();
        Config::instance()->set('env', 'test');
        Config::instance()->set('security.totp_required', false);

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

        // Current session stays logged in (Auth::login refreshed pwd_at).
        $this->get('/admin/_me')->assertStatus(200)->assertSee((string) $userId);

        // Simulate another session still holding the old pwd_at.
        $session->set('pwd_at', $oldPwdAt);
        /** @var Auth $auth */
        $auth = Kernel::instance()->container()->get(Auth::class);
        $auth->clearMemo();
        $this->get('/admin/_me')->assertRedirect('/admin/portal?next=%2Fadmin%2F_me');
    }

    public function testRegenerateRecoveryCodes(): void
    {
        Config::instance()->set('security.totp_required', true);
        $this->clock('2026-06-15T12:00:00Z');
        $this->createUserWithTotp('admin@example.test');
        $oldCode = $this->recoveryPlain[0];

        $this->loginWithTotp('admin@example.test');

        $response = $this->postRecoveryCodes($this->password);
        $response->assertStatus(200);
        $this->assertStringContains('Запазете тези кодове', $response->body());
        $this->assertTrue(preg_match_all('/[a-z2-9]{4}-[a-z2-9]{4}/', $response->body()) >= 10);

        $this->postLogout();

        $this->postPortal('admin@example.test', $this->password)->assertRedirect('/admin/2fa');
        $old = $this->postTotp($oldCode);
        $old->assertStatus(401);
        $this->assertStringContains('Невалиден код.', $old->body());
    }

    private function createAndLogin(string $email): int
    {
        $id = $this->users->create($email, 'Админ', Passwords::hash($this->password));
        $this->postPortal($email, $this->password)->assertRedirect('/admin/');
        return $id;
    }

    private function createUserWithTotp(string $email): int
    {
        $id = $this->users->create($email, 'Админ', Passwords::hash($this->password));
        $this->totpSecret = Totp::generateSecret();
        $crypto = new Crypto((string) config('security.app_key'));
        $generated = RecoveryCodes::generate();
        $this->recoveryPlain = $generated['plain'];
        $this->users->setTotp($id, $crypto->encrypt($this->totpSecret), $generated['hashes']);
        return $id;
    }

    private function loginWithTotp(string $email): void
    {
        $this->postPortal($email, $this->password)->assertRedirect('/admin/2fa');
        $code = Totp::code($this->totpSecret, Totp::stepAt($this->nowTs()));
        $this->postTotp($code)->assertRedirect('/admin/');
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

    private function postRecoveryCodes(string $current): \App\Testing\TestResponse
    {
        $this->get('/admin/account');
        return $this->post('/admin/account/recovery-codes', [
            '_csrf' => $this->csrfToken(),
            'current_password' => $current,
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

    private function postTotp(string $code): \App\Testing\TestResponse
    {
        return $this->post('/admin/2fa', [
            '_csrf' => $this->csrfToken(),
            'code' => $code,
        ], $this->originHeaders());
    }

    private function postLogout(): \App\Testing\TestResponse
    {
        return $this->post('/admin/logout', ['_csrf' => $this->csrfToken()], $this->originHeaders());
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

    private function nowTs(): int
    {
        return Kernel::instance()->container()->get(\App\Core\Clock::class)->now()->getTimestamp();
    }
}
