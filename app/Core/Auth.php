<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\AdminUserRepository;

final class Auth
{
    /** @var array<string, mixed>|null|false */
    private array|null|false $memo = false;

    public function __construct(
        private Session $session,
        private AdminUserRepository $users,
        private Clock $clock,
    ) {
    }

    /** @param array<string, mixed> $user */
    public function login(array $user, string $ip): void
    {
        $this->session->regenerate();
        $now = $this->clock->now()->getTimestamp();
        $this->session->set('admin_id', (int) $user['id']);
        $this->session->set('login_at', $now);
        $this->session->set('last_seen', $now);
        $this->session->set('pwd_at', (string) $user['password_changed_at']);
        $this->memo = false;
    }

    public function logout(): void
    {
        $this->session->forget('admin_id');
        $this->session->forget('login_at');
        $this->session->forget('last_seen');
        $this->session->forget('pwd_at');
        $this->session->regenerate();
        $this->memo = null;
    }

    /** @return array<string, mixed>|null */
    public function user(): ?array
    {
        if ($this->memo !== false) {
            return $this->memo;
        }

        $adminId = $this->session->get('admin_id');
        if (!is_int($adminId) && !(is_string($adminId) && ctype_digit($adminId))) {
            $this->memo = null;
            return null;
        }
        $adminId = (int) $adminId;

        $loginAt = $this->session->get('login_at');
        $lastSeen = $this->session->get('last_seen');
        $pwdAt = $this->session->get('pwd_at');
        if (!is_int($loginAt) && !(is_string($loginAt) && ctype_digit((string) $loginAt))) {
            $this->logout();
            $this->memo = null;
            return null;
        }
        if (!is_int($lastSeen) && !(is_string($lastSeen) && ctype_digit((string) $lastSeen))) {
            $this->logout();
            $this->memo = null;
            return null;
        }
        $loginAt = (int) $loginAt;
        $lastSeen = (int) $lastSeen;
        $pwdAt = is_string($pwdAt) ? $pwdAt : null;

        $now = $this->clock->now()->getTimestamp();
        $idle = (int) config('session.idle_seconds', 7200);
        $absolute = (int) config('session.absolute_seconds', 43200);

        if ($now - $lastSeen > $idle || $now - $loginAt > $absolute) {
            $this->logout();
            $this->memo = null;
            return null;
        }

        $user = $this->users->find($adminId);
        if ($user === null || (int) ($user['is_active'] ?? 0) !== 1) {
            $this->logout();
            $this->memo = null;
            return null;
        }
        if ($pwdAt === null || (string) $user['password_changed_at'] !== $pwdAt) {
            $this->logout();
            $this->memo = null;
            return null;
        }

        $this->session->set('last_seen', $now);
        $this->memo = $user;
        return $user;
    }

    public function id(): ?int
    {
        $user = $this->user();
        return $user === null ? null : (int) $user['id'];
    }

    /** Clear the per-request user memo (call at the start of each request). */
    public function clearMemo(): void
    {
        $this->memo = false;
    }
}
