<?php
declare(strict_types=1);

namespace App\Core;

final class Session
{
    /** @var array<string, mixed> */
    private array $memory = [];

    private string $memoryId = '';

    private bool $started = false;

    private bool $useMemory = false;

    public function start(): void
    {
        if ($this->started) {
            return;
        }

        $this->useMemory = (string) config('env') === 'test';

        if ($this->useMemory) {
            if ($this->memoryId === '') {
                $this->memoryId = bin2hex(random_bytes(24));
            }
            $this->started = true;
            return;
        }

        $name = (string) config('session.name', 'domora_admin');
        $storage = rtrim((string) config('paths.storage'), '/');
        $savePath = $storage . '/sessions';
        if (!is_dir($savePath)) {
            mkdir($savePath, 0700, true);
        }

        $secure = true;
        $env = (string) config('env');
        if ($env === 'local' || $env === 'test') {
            $appUrl = (string) config('app_url', '');
            $secure = str_starts_with($appUrl, 'https://');
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.sid_length', '48');
        ini_set('session.sid_bits_per_character', '6');
        ini_set('session.gc_probability', '0');
        ini_set('session.save_path', $savePath);
        session_name($name);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $this->started = true;
    }

    public function get(string $k, mixed $d = null): mixed
    {
        $this->ensureStarted();
        if ($this->useMemory) {
            return array_key_exists($k, $this->memory) ? $this->memory[$k] : $d;
        }
        return array_key_exists($k, $_SESSION) ? $_SESSION[$k] : $d;
    }

    public function set(string $k, mixed $v): void
    {
        $this->ensureStarted();
        if ($this->useMemory) {
            $this->memory[$k] = $v;
            return;
        }
        $_SESSION[$k] = $v;
    }

    public function forget(string $k): void
    {
        $this->ensureStarted();
        if ($this->useMemory) {
            unset($this->memory[$k]);
            return;
        }
        unset($_SESSION[$k]);
    }

    public function regenerate(): void
    {
        $this->ensureStarted();
        if ($this->useMemory) {
            $this->memoryId = bin2hex(random_bytes(24));
            return;
        }
        session_regenerate_id(true);
    }

    public function destroy(): void
    {
        $this->ensureStarted();
        if ($this->useMemory) {
            $this->memory = [];
            $this->memoryId = bin2hex(random_bytes(24));
            return;
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'] ?? '',
                'secure' => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
        $this->started = false;
    }

    public function flash(string $k, ?string $msg = null): ?string
    {
        $key = '_flash.' . $k;
        if ($msg !== null) {
            $this->set($key, $msg);
            return null;
        }
        $value = $this->get($key);
        $this->forget($key);
        return is_string($value) ? $value : null;
    }

    public function id(): string
    {
        $this->ensureStarted();
        if ($this->useMemory) {
            return $this->memoryId;
        }
        return (string) session_id();
    }

    private function ensureStarted(): void
    {
        if (!$this->started) {
            $this->start();
        }
    }
}
