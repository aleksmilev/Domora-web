<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Logger;
use App\Core\Mailer;
use App\Core\Passwords;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\AdminUserRepository;
use App\Models\AuditLog;
use App\Services\LoginThrottle;
use DateTimeZone;

final class AuthController
{
    public function __construct(
        private View $view,
        private Auth $auth,
        private Session $session,
        private AdminUserRepository $users,
        private LoginThrottle $throttle,
        private AuditLog $audit,
        private Clock $clock,
        private Mailer $mailer,
        private Logger $log,
    ) {
    }

    public function portalForm(Request $request): Response
    {
        if ($this->auth->user() !== null) {
            return Response::redirect('/admin/');
        }
        $next = (string) $request->query('next', '');
        $flash = $this->session->flash('auth');
        return $this->portalResponse([
            'email' => '',
            'message' => $flash ?? '',
            'next' => $next,
        ]);
    }

    public function portalSubmit(Request $request): Response
    {
        if ($this->auth->user() !== null) {
            return Response::redirect('/admin/');
        }

        $email = strtolower(trim((string) $request->input('email', '')));
        $password = (string) $request->input('password', '');
        $next = (string) $request->input('next', $request->query('next', ''));
        $ip = $request->ip();

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || $password === '') {
            return $this->portalResponse([
                'email' => $email,
                'message' => 'Попълнете имейл и парола.',
                'next' => $next,
            ], 422);
        }

        if ($this->throttle->blocked($email, $ip)) {
            return $this->portalResponse([
                'email' => $email,
                'message' => 'Твърде много неуспешни опити. Опитайте отново след 15 минути.',
                'next' => $next,
            ], 429);
        }

        $user = $this->users->findByEmail($email);
        $active = $user !== null && (int) ($user['is_active'] ?? 0) === 1;
        $hash = ($user !== null && $active)
            ? (string) $user['password_hash']
            : Passwords::dummyHash();

        $ok = Passwords::verify($password, $hash);
        if (!$ok || $user === null || !$active) {
            $this->throttle->record($email, $ip, 'password', false);
            return $this->portalResponse([
                'email' => $email,
                'message' => 'Невалиден имейл или парола.',
                'next' => $next,
            ], 401);
        }

        $this->throttle->record($email, $ip, 'password', true);
        if (Passwords::needsRehash((string) $user['password_hash'])) {
            $this->users->updatePassword((int) $user['id'], Passwords::hash($password));
            $fresh = $this->users->find((int) $user['id']);
            if ($fresh !== null) {
                $user = $fresh;
            }
        }

        $this->session->set('login_next', $next);
        return $this->completeLogin($user, $ip);
    }

    public function logout(Request $request): Response
    {
        $id = $this->auth->id();
        $this->auth->logout();
        if ($id !== null) {
            $this->audit->record($id, 'logout', 'admin', $id, 'Изход от администрацията', $request->ip());
        }
        return Response::redirect('/admin/portal');
    }

    /** @param array<string, mixed> $user */
    private function completeLogin(array $user, string $ip, ?string $flash = null): Response
    {
        $next = (string) $this->session->get('login_next', '');
        $this->session->forget('login_next');

        $this->auth->login($user, $ip);
        $this->users->recordLogin((int) $user['id'], $ip);

        $this->audit->record(
            (int) $user['id'],
            'login',
            'admin',
            (int) $user['id'],
            'Вход в администрацията',
            $ip
        );

        $this->sendLoginAlert((string) $user['email'], $ip);

        if ($flash !== null) {
            $this->session->flash('auth', $flash);
        }

        return Response::redirect($this->safeNext($next));
    }

    private function safeNext(string $next): string
    {
        $next = trim($next);
        if ($next === '' || str_starts_with($next, '//')) {
            return '/admin/';
        }
        if (preg_match('#^/admin(/[^\s]*)?$#', $next) !== 1) {
            return '/admin/';
        }
        return $next;
    }

    private function sendLoginAlert(string $email, string $ip): void
    {
        try {
            $sofia = $this->clock->now()->setTimezone(new DateTimeZone('Europe/Sofia'));
            $body = $this->view->render('emails/admin-login.txt', [
                'when' => $sofia->format('d.m.Y H:i'),
                'ip' => $ip,
            ]);
            $this->mailer->send($email, 'Нов вход в администрацията', $body);
        } catch (\Throwable $e) {
            $this->log->warning('admin login email failed', [
                'class' => $e::class,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param array{email?: string, message?: string, next?: string} $data
     */
    private function portalResponse(array $data, int $status = 200): Response
    {
        $html = $this->view->render('admin/portal', [
            'title' => 'Административен вход',
            'email' => (string) ($data['email'] ?? ''),
            'message' => (string) ($data['message'] ?? ''),
            'next' => (string) ($data['next'] ?? ''),
        ], 'layouts/auth');
        return Response::html($html, $status);
    }
}
