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

final class LoginFlowTest extends HttpTestCase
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
        Config::instance()->set('security.totp_required', true);
        Config::instance()->set('mail.enabled', true);
        Config::instance()->set('mail.transport', 'file');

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

    public function testLoginWithTotp(): void
    {
        $this->clock('2026-06-15T12:00:00Z');
        $userId = $this->createUserWithTotp('admin@example.test');

        $r = $this->postPortal('admin@example.test', $this->password);
        $r->assertRedirect('/admin/2fa');

        $code = Totp::code($this->totpSecret, Totp::stepAt($this->nowTs()));
        $r2 = $this->postTotp($code);
        $r2->assertRedirect('/admin/');

        $this->get('/admin/_me')->assertStatus(200)->assertSee((string) $userId);
    }

    public function testWrongPasswordGeneric(): void
    {
        $this->createUserWithTotp('admin@example.test');

        $wrong = $this->postPortal('admin@example.test', 'wrong-password-xx');
        $wrong->assertStatus(401);
        $this->assertStringContains('Невалиден имейл или парола.', $wrong->body());

        $unknown = $this->postPortal('nobody@example.test', 'wrong-password-xx');
        $unknown->assertStatus(401);
        $this->assertStringContains('Невалиден имейл или парола.', $unknown->body());
        $this->assertSame(
            $this->extractMessage($wrong->body()),
            $this->extractMessage($unknown->body())
        );
    }

    public function testThrottleByIp(): void
    {
        $this->clock('2026-06-15T12:00:00Z');
        $this->createUserWithTotp('real@example.test');

        for ($i = 0; $i < 5; $i++) {
            $this->withIp('10.0.0.1');
            $this->postPortal("fail{$i}@example.test", 'wrong-password-xx')->assertStatus(401);
        }

        $this->withIp('10.0.0.1');
        $blocked = $this->postPortal('real@example.test', $this->password);
        $blocked->assertStatus(429);
        $this->assertStringContains('Твърде много неуспешни опити', $blocked->body());
    }

    public function testThrottleByEmail(): void
    {
        $this->clock('2026-06-15T12:00:00Z');
        $this->createUserWithTotp('target@example.test');

        for ($i = 1; $i <= 5; $i++) {
            $this->withIp("10.0.1.{$i}");
            $this->postPortal('target@example.test', 'wrong-password-xx')->assertStatus(401);
        }

        $this->withIp('10.0.1.99');
        $this->postPortal('target@example.test', $this->password)->assertStatus(429);
    }

    public function testThrottleExpires(): void
    {
        $this->clock('2026-06-15T12:00:00Z');
        $this->createUserWithTotp('admin@example.test');

        for ($i = 0; $i < 5; $i++) {
            $this->postPortal('admin@example.test', 'wrong-password-xx')->assertStatus(401);
        }
        $this->postPortal('admin@example.test', $this->password)->assertStatus(429);

        $this->clock('2026-06-15T12:15:01Z');
        $this->postPortal('admin@example.test', $this->password)->assertRedirect('/admin/2fa');
    }

    public function testTotpReplay(): void
    {
        $this->clock('2026-06-15T12:00:00Z');
        $this->createUserWithTotp('admin@example.test');
        $step = Totp::stepAt($this->nowTs());
        $code = Totp::code($this->totpSecret, $step);

        $this->postPortal('admin@example.test', $this->password)->assertRedirect('/admin/2fa');
        $this->postTotp($code)->assertRedirect('/admin/');
        $this->postLogout();

        $this->postPortal('admin@example.test', $this->password)->assertRedirect('/admin/2fa');
        $replay = $this->postTotp($code);
        $replay->assertStatus(401);
        $this->assertStringContains('Невалиден код.', $replay->body());
    }

    public function testRecoveryCode(): void
    {
        $this->clock('2026-06-15T12:00:00Z');
        $this->createUserWithTotp('admin@example.test');
        $code = $this->recoveryPlain[0];

        $this->postPortal('admin@example.test', $this->password)->assertRedirect('/admin/2fa');
        $this->postTotp($code)->assertRedirect('/admin/');
        $this->postLogout();

        $this->postPortal('admin@example.test', $this->password)->assertRedirect('/admin/2fa');
        $again = $this->postTotp($code);
        $again->assertStatus(401);
        $this->assertStringContains('Невалиден код.', $again->body());
    }

    public function testPendingExpires(): void
    {
        $this->clock('2026-06-15T12:00:00Z');
        $this->createUserWithTotp('admin@example.test');
        $this->postPortal('admin@example.test', $this->password)->assertRedirect('/admin/2fa');

        $this->clock('2026-06-15T12:05:01Z');
        $code = Totp::code($this->totpSecret, Totp::stepAt($this->nowTs()));
        $this->postTotp($code)->assertRedirect('/admin/portal');
    }

    public function testNextMustBeAdminPath(): void
    {
        $this->clock('2026-06-15T12:00:00Z');
        Config::instance()->set('security.totp_required', false);
        $this->createUserPlain('admin@example.test');

        $this->postPortal('admin@example.test', $this->password, 'https://evil.example')
            ->assertRedirect('/admin/');
        $this->postLogout();

        $this->postPortal('admin@example.test', $this->password, '//evil.example')
            ->assertRedirect('/admin/');
        $this->postLogout();

        $this->postPortal('admin@example.test', $this->password, '/admin/manage?tab=orders')
            ->assertRedirect('/admin/manage?tab=orders');
    }

    public function testSetupFlow(): void
    {
        $this->clock('2026-06-15T12:00:00Z');
        $userId = $this->createUserPlain('new@example.test');

        $this->postPortal('new@example.test', $this->password)->assertRedirect('/admin/2fa/setup');

        $setup = $this->get('/admin/2fa/setup');
        $setup->assertStatus(200);
        $this->assertMatches('/[A-Z2-7]{4}(?:\s+[A-Z2-7]{4}){7}/', $setup->body());

        /** @var Session $session */
        $session = Kernel::instance()->container()->get(Session::class);
        $secret = $session->get('totp_setup_secret');
        $this->assertTrue(is_string($secret) && strlen($secret) === 32);

        $code = Totp::code($secret, Totp::stepAt($this->nowTs()));
        $confirm = $this->postSetup($code);
        $confirm->assertStatus(200);
        $this->assertStringContains('Запазете тези кодове', $confirm->body());
        $this->assertTrue(preg_match_all('/[a-z2-9]{4}-[a-z2-9]{4}/', $confirm->body()) >= 10);

        $row = $this->users->find($userId);
        $this->assertTrue($row !== null);
        $enc = $row['totp_secret_enc'] ?? null;
        $this->assertTrue(is_string($enc) && $enc !== '');
        $this->assertTrue($enc !== $secret);
    }

    public function testLogoutNeedsCsrf(): void
    {
        $this->clock('2026-06-15T12:00:00Z');
        Config::instance()->set('security.totp_required', false);
        $this->createUserPlain('admin@example.test');
        $this->postPortal('admin@example.test', $this->password)->assertRedirect('/admin/');

        $this->post('/admin/logout', [], $this->originHeaders())
            ->assertStatus(403);

        $this->postLogout()->assertRedirect('/admin/portal');
        $this->get('/admin/_me')->assertRedirect('/admin/portal?next=%2Fadmin%2F_me');
    }

    public function testTotpOptional(): void
    {
        $this->clock('2026-06-15T12:00:00Z');
        Config::instance()->set('security.totp_required', false);
        $userId = $this->createUserPlain('admin@example.test');

        $this->postPortal('admin@example.test', $this->password)->assertRedirect('/admin/');
        $this->get('/admin/_me')->assertStatus(200)->assertSee((string) $userId);
    }

    private function createUserPlain(string $email): int
    {
        return $this->users->create($email, 'Админ', Passwords::hash($this->password));
    }

    private function createUserWithTotp(string $email): int
    {
        $id = $this->createUserPlain($email);
        $this->totpSecret = Totp::generateSecret();
        $crypto = new Crypto((string) config('security.app_key'));
        $generated = RecoveryCodes::generate();
        $this->recoveryPlain = $generated['plain'];
        $this->users->setTotp($id, $crypto->encrypt($this->totpSecret), $generated['hashes']);
        return $id;
    }

    private function postPortal(string $email, string $password, ?string $next = null): \App\Testing\TestResponse
    {
        $this->get('/admin/portal' . ($next !== null ? '?next=' . rawurlencode($next) : ''));
        $token = $this->csrfToken();
        $body = [
            '_csrf' => $token,
            'email' => $email,
            'password' => $password,
        ];
        if ($next !== null) {
            $body['next'] = $next;
        }
        return $this->post('/admin/portal', $body, $this->originHeaders());
    }

    private function postTotp(string $code): \App\Testing\TestResponse
    {
        $token = $this->csrfToken();
        return $this->post('/admin/2fa', [
            '_csrf' => $token,
            'code' => $code,
        ], $this->originHeaders());
    }

    private function postSetup(string $code): \App\Testing\TestResponse
    {
        $token = $this->csrfToken();
        return $this->post('/admin/2fa/setup', [
            '_csrf' => $token,
            'code' => $code,
        ], $this->originHeaders());
    }

    private function postLogout(): \App\Testing\TestResponse
    {
        $token = $this->csrfToken();
        return $this->post('/admin/logout', ['_csrf' => $token], $this->originHeaders());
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

    private function extractMessage(string $html): string
    {
        if (preg_match('/id="portal-message"[^>]*>(.*?)<\/p>/s', $html, $m) === 1) {
            return trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        return $html;
    }

    private function nowTs(): int
    {
        return Kernel::instance()->container()->get(\App\Core\Clock::class)->now()->getTimestamp();
    }
}
