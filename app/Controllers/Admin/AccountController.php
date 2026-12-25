<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Passwords;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\UnauthorizedException;
use App\Core\ValidationException;
use App\Core\View;
use App\Models\AdminUserRepository;
use App\Models\AuditLog;
use App\Services\LoginThrottle;
use DateTimeImmutable;
use DateTimeZone;

final class AccountController
{
    public function __construct(
        private View $view,
        private Auth $auth,
        private Session $session,
        private AdminUserRepository $users,
        private AuditLog $audit,
        private LoginThrottle $throttle,
    ) {
    }

    public function show(Request $request): Response
    {
        $user = $this->requireUser();
        $flash = $this->session->flash('account');
        return $this->accountPage($user, [
            'flash' => $flash ?? '',
            'passwordMessage' => '',
        ]);
    }

    public function changePassword(Request $request): Response
    {
        $user = $this->requireUser();
        $current = (string) $request->input('current_password', '');
        $new = (string) $request->input('new_password', '');
        $confirm = (string) $request->input('new_password_confirm', '');

        $email = (string) $user['email'];
        if ($this->throttle->blocked($email, $request->ip())) {
            return $this->accountPage($user, [
                'flash' => '',
                'passwordMessage' => 'Твърде много неуспешни опити. Опитайте отново след 15 минути.',
            ], 429);
        }

        if (!Passwords::verify($current, (string) $user['password_hash'])) {
            $this->throttle->record($email, $request->ip(), 'password', false);
            return $this->accountPage($user, [
                'flash' => '',
                'passwordMessage' => 'Текущата парола е грешна.',
            ], 422);
        }

        if ($new !== $confirm) {
            return $this->accountPage($user, [
                'flash' => '',
                'passwordMessage' => 'Паролите не съвпадат.',
            ], 422);
        }

        try {
            Passwords::validateNew($new, (string) $user['email']);
        } catch (ValidationException $e) {
            return $this->accountPage($user, [
                'flash' => '',
                'passwordMessage' => $e->getMessage(),
            ], 422);
        }

        $this->users->updatePassword((int) $user['id'], Passwords::hash($new));
        $fresh = $this->users->find((int) $user['id']);
        if ($fresh === null) {
            throw new \RuntimeException('Admin user disappeared after password change.');
        }

        $this->auth->login($fresh, $request->ip());
        $this->audit->record(
            (int) $fresh['id'],
            'password',
            'admin',
            (int) $fresh['id'],
            'Сменена парола',
            $request->ip()
        );
        $this->session->flash('account', 'Паролата е сменена.');

        return $this->accountPage($fresh, [
            'flash' => 'Паролата е сменена.',
            'passwordMessage' => '',
        ]);
    }

    /** @return array<string, mixed> */
    private function requireUser(): array
    {
        $user = $this->auth->user();
        if ($user === null) {
            throw new UnauthorizedException();
        }
        return $user;
    }

    /**
     * @param array<string, mixed> $user
     * @param array{flash: string, passwordMessage: string} $messages
     */
    private function accountPage(array $user, array $messages, int $status = 200): Response
    {
        $lastLogin = '';
        $raw = $user['last_login_at'] ?? null;
        if (is_string($raw) && $raw !== '') {
            $utc = new DateTimeImmutable($raw, new DateTimeZone('UTC'));
            $lastLogin = $utc->setTimezone(new DateTimeZone('Europe/Sofia'))->format('d.m.Y H:i');
        }

        $html = $this->view->render('admin/account', [
            'title' => 'Акаунт',
            'name' => (string) ($user['name'] ?? ''),
            'email' => (string) ($user['email'] ?? ''),
            'lastLogin' => $lastLogin,
            'flash' => $messages['flash'],
            'passwordMessage' => $messages['passwordMessage'],
        ], 'layouts/auth');
        return Response::html($html, $status);
    }
}
