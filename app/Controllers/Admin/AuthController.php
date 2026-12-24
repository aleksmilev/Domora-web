<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Crypto;
use App\Core\Logger;
use App\Core\Mailer;
use App\Core\Passwords;
use App\Core\RecoveryCodes;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Totp;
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
        private Crypto $crypto,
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
            : Passwords::DUMMY_HASH;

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

        $this->session->regenerate();
        $this->auth->setPending((int) $user['id']);
        $this->session->set('login_next', $next);

        if (config('security.totp_required') !== true) {
            return $this->completeLogin($user, $ip);
        }

        $hasTotp = isset($user['totp_secret_enc']) && $user['totp_secret_enc'] !== null && $user['totp_secret_enc'] !== '';
        if ($hasTotp) {
            return Response::redirect('/admin/2fa');
        }
        return Response::redirect('/admin/2fa/setup');
    }

    public function twoFactorForm(Request $request): Response
    {
        if ($this->auth->pendingUserId() === null) {
            return Response::redirect('/admin/portal');
        }
        return $this->twoFactorResponse(['message' => '', 'recovery' => false]);
    }

    public function twoFactorSubmit(Request $request): Response
    {
        $pendingId = $this->auth->pendingUserId();
        if ($pendingId === null) {
            $this->session->flash('auth', 'Сесията изтече. Влезте отново.');
            return Response::redirect('/admin/portal');
        }

        $ip = $request->ip();
        $user = $this->users->find($pendingId);
        if ($user === null) {
            $this->auth->clearPending();
            $this->session->flash('auth', 'Сесията изтече. Влезте отново.');
            return Response::redirect('/admin/portal');
        }
        $email = (string) $user['email'];

        if ($this->throttle->blocked($email, $ip)) {
            return $this->twoFactorResponse([
                'message' => 'Твърде много неуспешни опити. Опитайте отново след 15 минути.',
                'recovery' => false,
            ], 429);
        }

        $code = trim((string) $request->input('code', ''));
        $usedRecovery = false;
        $remainingCodes = 0;

        if (preg_match('/^\d{6}$/', $code) === 1) {
            $secretEnc = $user['totp_secret_enc'] ?? null;
            if (!is_string($secretEnc) || $secretEnc === '') {
                $this->throttle->record($email, $ip, 'totp', false);
                return $this->twoFactorResponse(['message' => 'Невалиден код.', 'recovery' => false], 401);
            }
            try {
                $secret = $this->crypto->decrypt($secretEnc);
            } catch (\Throwable) {
                $this->throttle->record($email, $ip, 'totp', false);
                return $this->twoFactorResponse(['message' => 'Невалиден код.', 'recovery' => false], 401);
            }
            $last = $user['totp_last_step'] ?? null;
            $lastStep = $last === null ? null : (int) $last;
            $matched = Totp::verify(
                $secret,
                $code,
                Totp::stepAt($this->clock->now()->getTimestamp()),
                $lastStep
            );
            if ($matched === null) {
                $this->throttle->record($email, $ip, 'totp', false);
                return $this->twoFactorResponse(['message' => 'Невалиден код.', 'recovery' => false], 401);
            }
            $this->users->setTotpLastStep($pendingId, $matched);
        } else {
            $hashes = $this->decodeRecoveryHashes($user['recovery_codes'] ?? null);
            $remaining = RecoveryCodes::consume($code, $hashes);
            if ($remaining === null) {
                $this->throttle->record($email, $ip, 'totp', false);
                return $this->twoFactorResponse(['message' => 'Невалиден код.', 'recovery' => true], 401);
            }
            $this->users->setRecoveryCodes($pendingId, $remaining);
            $usedRecovery = true;
            $remainingCodes = count($remaining);
        }

        $this->throttle->record($email, $ip, 'totp', true);
        $fresh = $this->users->find($pendingId);
        if ($fresh === null) {
            $this->session->flash('auth', 'Сесията изтече. Влезте отново.');
            return Response::redirect('/admin/portal');
        }
        $recoveryFlash = $usedRecovery
            ? ('Използвахте код за възстановяване. Остават ' . $remainingCodes . ' кода.')
            : null;
        return $this->completeLogin($fresh, $ip, $recoveryFlash);
    }

    public function setupForm(Request $request): Response
    {
        $pendingId = $this->auth->pendingUserId();
        if ($pendingId === null) {
            return Response::redirect('/admin/portal');
        }
        $user = $this->users->find($pendingId);
        if ($user === null) {
            return Response::redirect('/admin/portal');
        }
        if (isset($user['totp_secret_enc']) && $user['totp_secret_enc'] !== null && $user['totp_secret_enc'] !== '') {
            return Response::redirect('/admin/2fa');
        }

        $secret = $this->session->get('totp_setup_secret');
        if (!is_string($secret) || strlen($secret) !== 32) {
            $secret = Totp::generateSecret();
            $this->session->set('totp_setup_secret', $secret);
        }

        $email = (string) $user['email'];
        $grouped = trim(chunk_split($secret, 4, ' '));
        $uri = Totp::uri($secret, $email);

        return $this->authHtml('admin/twofactor-setup', [
            'title' => 'Настройка на двуфакторна автентикация',
            'secretGrouped' => $grouped,
            'otpauthUri' => $uri,
            'message' => '',
        ]);
    }

    public function setupSubmit(Request $request): Response
    {
        if ((string) $request->input('continue', '') === '1') {
            return $this->continueAfterSetup($request);
        }

        $pendingId = $this->auth->pendingUserId();
        if ($pendingId === null) {
            $this->session->flash('auth', 'Сесията изтече. Влезте отново.');
            return Response::redirect('/admin/portal');
        }
        $user = $this->users->find($pendingId);
        if ($user === null) {
            return Response::redirect('/admin/portal');
        }

        $secret = $this->session->get('totp_setup_secret');
        if (!is_string($secret) || strlen($secret) !== 32) {
            return Response::redirect('/admin/2fa/setup');
        }

        $code = trim((string) $request->input('code', ''));
        $matched = Totp::verify(
            $secret,
            $code,
            Totp::stepAt($this->clock->now()->getTimestamp()),
            null
        );
        if ($matched === null) {
            $grouped = trim(chunk_split($secret, 4, ' '));
            return $this->authHtml('admin/twofactor-setup', [
                'title' => 'Настройка на двуфакторна автентикация',
                'secretGrouped' => $grouped,
                'otpauthUri' => Totp::uri($secret, (string) $user['email']),
                'message' => 'Невалиден код.',
            ], 401);
        }

        $generated = RecoveryCodes::generate();
        $enc = $this->crypto->encrypt($secret);
        $this->users->setTotp($pendingId, $enc, $generated['hashes']);
        $this->users->setTotpLastStep($pendingId, $matched);
        $this->session->forget('totp_setup_secret');
        $this->session->set('totp_setup_done', true);

        $this->audit->record(
            $pendingId,
            'totp',
            'admin',
            $pendingId,
            'Активирана двуфакторна автентикация',
            $request->ip()
        );

        return $this->authHtml('admin/recovery-codes', [
            'title' => 'Кодове за възстановяване',
            'codes' => $generated['plain'],
            'message' => 'Запазете тези кодове на сигурно място. Всеки код може да се използва само веднъж.',
        ]);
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

    private function continueAfterSetup(Request $request): Response
    {
        $pendingId = $this->auth->pendingUserId();
        if ($pendingId === null) {
            $this->session->flash('auth', 'Сесията изтече. Влезте отново.');
            return Response::redirect('/admin/portal');
        }
        $user = $this->users->find($pendingId);
        if ($user === null || !($user['totp_secret_enc'] ?? null)) {
            return Response::redirect('/admin/portal');
        }
        return $this->completeLogin($user, $request->ip());
    }

    /** @param array<string, mixed> $user */
    private function completeLogin(array $user, string $ip, ?string $flash = null): Response
    {
        $next = (string) $this->session->get('login_next', '');
        $this->session->forget('login_next');

        $this->auth->login($user, $ip);
        $this->users->recordLogin((int) $user['id'], $ip);
        $this->auth->clearPending();
        $this->session->forget('totp_setup_secret');
        $this->session->forget('totp_setup_done');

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
        return $this->authHtml('admin/portal', [
            'title' => 'Административен вход',
            'email' => (string) ($data['email'] ?? ''),
            'message' => (string) ($data['message'] ?? ''),
            'next' => (string) ($data['next'] ?? ''),
        ], $status);
    }

    /**
     * @param array{message?: string, recovery?: bool} $data
     */
    private function twoFactorResponse(array $data, int $status = 200): Response
    {
        return $this->authHtml('admin/twofactor', [
            'title' => 'Двуфакторна автентикация',
            'message' => (string) ($data['message'] ?? ''),
            'recovery' => (bool) ($data['recovery'] ?? false),
        ], $status);
    }

    /** @param array<string, mixed> $data */
    private function authHtml(string $template, array $data, int $status = 200): Response
    {
        $html = $this->view->render($template, $data, 'layouts/auth');
        return Response::html($html, $status);
    }

    /** @return list<string> */
    private function decodeRecoveryHashes(mixed $raw): array
    {
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }
        if (!is_array($decoded)) {
            return [];
        }
        $out = [];
        foreach ($decoded as $item) {
            if (is_string($item) && $item !== '') {
                $out[] = $item;
            }
        }
        return $out;
    }
}
