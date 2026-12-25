<?php
declare(strict_types=1);

namespace App\Testing;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Kernel;
use App\Core\Passwords;
use App\Core\Request;
use App\Core\Session;
use App\Models\AdminUserRepository;
use DateTimeImmutable;
use DateTimeZone;

abstract class HttpTestCase extends DatabaseTestCase
{
    /** @var array<string, string> */
    private array $cookies = [];

    private string $clientIp = '127.0.0.1';

    private bool $actingAsAdmin = false;

    private bool $omitCsrfOnce = false;

    public function setUp(): void
    {
        // Page cache is process-global on disk; keep it off unless a test binds its own dir.
        Config::instance()->set('cache.enabled', false);
        // Fresh kernel each HTTP test so routes like /_boom do not leak.
        new Kernel();
        parent::setUp();
        $this->clientIp = '127.0.0.1';
        $this->actingAsAdmin = false;
        $this->omitCsrfOnce = false;
    }

    /** Public-id path of the product with this slug (archived ones included). */
    protected function productPath(string $slug): string
    {
        $row = $this->db()->one('SELECT public_id FROM products WHERE slug = :s', ['s' => $slug]);
        return '/product/' . ($row === null ? '000000000' : (string) $row['public_id']);
    }

    /** Public-id path of the category with this slug. */
    protected function categoryPath(string $slug): string
    {
        $row = $this->db()->one('SELECT public_id FROM categories WHERE slug = :s', ['s' => $slug]);
        return '/category/' . ($row === null ? '000000000' : (string) $row['public_id']);
    }

    /** @param array<string, string> $headers */
    protected function get(string $uri, array $headers = []): TestResponse
    {
        return $this->call('GET', $uri, [], $headers);
    }

    /**
     * @param array<string, mixed> $form
     * @param array<string, string> $headers
     */
    protected function post(string $uri, array $form = [], array $headers = []): TestResponse
    {
        return $this->call('POST', $uri, $form, $headers);
    }

    /**
     * @param array<string, mixed> $json
     * @param array<string, string> $headers
     */
    protected function postJson(string $uri, array $json, array $headers = []): TestResponse
    {
        $headers = array_merge(['Content-Type' => 'application/json'], $headers);
        $raw = json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return $this->call('POST', $uri, [], $headers, $raw);
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, array{tmp_name: string, name?: string, type?: string, error?: int, size?: int}> $files
     * @param array<string, string> $headers
     */
    protected function postMultipart(string $uri, array $fields, array $files, array $headers = []): TestResponse
    {
        $headers = array_merge(['Content-Type' => 'multipart/form-data'], $headers);
        return $this->call('POST', $uri, $fields, $headers, null, $files);
    }

    /**
     * Creates an admin user, logs it in, and auto-sends Origin + CSRF on later POSTs.
     */
    protected function actingAsAdmin(
        string $email = 'admin@example.test',
        string $name = 'Админ',
        string $password = 'correct-horse-battery',
    ): static {
        /** @var AdminUserRepository $users */
        $users = Kernel::instance()->container()->get(AdminUserRepository::class);
        $id = $users->create($email, $name, Passwords::hash($password));
        $user = $users->find($id);
        $this->assertTrue($user !== null);

        /** @var Session $session */
        $session = Kernel::instance()->container()->get(Session::class);
        $session->start();

        /** @var Auth $auth */
        $auth = Kernel::instance()->container()->get(Auth::class);
        $auth->login($user, $this->clientIp);

        $this->actingAsAdmin = true;
        return $this;
    }

    /** Next POST skips the auto X-CSRF-Token header (for CSRF-rejection tests). */
    protected function withoutCsrf(): static
    {
        $this->omitCsrfOnce = true;
        return $this;
    }

    protected function withCookie(string $name, string $value): static
    {
        $this->cookies[$name] = $value;
        return $this;
    }

    protected function withIp(string $ip): static
    {
        $this->clientIp = $ip;
        return $this;
    }

    protected function appOrigin(): string
    {
        $parts = parse_url((string) config('app_url'));
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            $this->fail('app_url is not a valid URL');
        }
        $origin = strtolower($parts['scheme']) . '://' . strtolower($parts['host']);
        if (isset($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }
        return $origin;
    }

    protected function clock(string $isoUtc): void
    {
        $fixed = new DateTimeImmutable($isoUtc, new DateTimeZone('UTC'));
        $container = Kernel::instance()->container();
        $container->set(
            Clock::class,
            static fn (): Clock => new Clock($fixed)
        );
        // Rebuild clock-dependent services so they pick up the new Clock.
        if ($container->has(\App\Models\AdminUserRepository::class)) {
            $container->set(
                \App\Models\AdminUserRepository::class,
                static fn ($c) => new \App\Models\AdminUserRepository(
                    $c->get(\App\Core\Database::class),
                    $c->get(Clock::class),
                )
            );
        }
        if ($container->has(\App\Models\AuditLog::class)) {
            $container->set(
                \App\Models\AuditLog::class,
                static fn ($c) => new \App\Models\AuditLog(
                    $c->get(\App\Core\Database::class),
                    $c->get(Clock::class),
                )
            );
        }
        if ($container->has(\App\Services\LoginThrottle::class)) {
            $container->set(
                \App\Services\LoginThrottle::class,
                static fn ($c) => new \App\Services\LoginThrottle(
                    $c->get(\App\Core\Database::class),
                    $c->get(Clock::class),
                )
            );
        }
        if ($container->has(Auth::class)) {
            $container->set(Auth::class, static function ($c): Auth {
                return new Auth(
                    $c->get(Session::class),
                    $c->get(\App\Models\AdminUserRepository::class),
                    $c->get(Clock::class),
                );
            });
        }
        if ($container->has(\App\Models\ContentRepository::class)) {
            $container->set(
                \App\Models\ContentRepository::class,
                static fn ($c) => new \App\Models\ContentRepository(
                    $c->get(\App\Core\Database::class),
                    $c->get(Clock::class),
                )
            );
        }
        if ($container->has(\App\Services\ContentEditor::class)) {
            $container->set(
                \App\Services\ContentEditor::class,
                static fn ($c) => new \App\Services\ContentEditor(
                    $c->get(\App\Services\Content::class),
                    $c->get(\App\Models\ContentRepository::class),
                    $c->get(\App\Models\ImageRepository::class),
                    $c->get(\App\Models\AuditLog::class),
                    $c->get(\App\Core\Database::class),
                    $c->get(\App\Services\CacheInvalidator::class),
                )
            );
        }
        if ($container->has(\App\Models\ProductRepository::class)) {
            $container->set(
                \App\Models\ProductRepository::class,
                static fn ($c) => new \App\Models\ProductRepository(
                    $c->get(\App\Core\Database::class),
                    $c->get(Clock::class),
                )
            );
        }
        if ($container->has(\App\Services\ProductEditor::class)) {
            $container->set(
                \App\Services\ProductEditor::class,
                static fn ($c) => new \App\Services\ProductEditor(
                    $c->get(\App\Core\Database::class),
                    $c->get(\App\Models\ProductRepository::class),
                    $c->get(\App\Models\CatalogRepository::class),
                    $c->get(\App\Models\ImageRepository::class),
                    $c->get(\App\Models\AuditLog::class),
                    $c->get(\App\Services\CacheInvalidator::class),
                    $c->get(Clock::class),
                )
            );
        }
        if ($container->has(\App\Models\CategoryRepository::class)) {
            $container->set(
                \App\Models\CategoryRepository::class,
                static fn ($c) => new \App\Models\CategoryRepository(
                    $c->get(\App\Core\Database::class),
                    $c->get(Clock::class),
                )
            );
        }
        if ($container->has(\App\Services\CategoryEditor::class)) {
            $container->set(
                \App\Services\CategoryEditor::class,
                static fn ($c) => new \App\Services\CategoryEditor(
                    $c->get(\App\Core\Database::class),
                    $c->get(\App\Models\CategoryRepository::class),
                    $c->get(\App\Models\CatalogRepository::class),
                    $c->get(\App\Models\ImageRepository::class),
                    $c->get(\App\Models\AuditLog::class),
                    $c->get(\App\Services\CacheInvalidator::class),
                    $c->get(Clock::class),
                )
            );
        }
        if ($container->has(\App\Models\SettingsRepository::class)) {
            $container->set(
                \App\Models\SettingsRepository::class,
                static fn ($c) => new \App\Models\SettingsRepository(
                    $c->get(\App\Core\Database::class),
                    $c->get(Clock::class),
                )
            );
        }
        if ($container->has(\App\Services\HomeEditor::class)) {
            $container->set(
                \App\Services\HomeEditor::class,
                static fn ($c) => new \App\Services\HomeEditor(
                    $c->get(\App\Core\Database::class),
                    $c->get(\App\Models\SettingsRepository::class),
                    $c->get(\App\Models\AuditLog::class),
                    $c->get(\App\Services\CacheInvalidator::class),
                )
            );
        }
        if ($container->has(\App\Services\PromotionLister::class)) {
            $container->set(
                \App\Services\PromotionLister::class,
                static fn ($c) => new \App\Services\PromotionLister(
                    $c->get(\App\Core\Database::class),
                    $c->get(Clock::class),
                )
            );
        }
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     * @param array<string, mixed> $files
     */
    private function call(
        string $method,
        string $uri,
        array $body = [],
        array $headers = [],
        ?string $rawBody = null,
        array $files = [],
    ): TestResponse {
        $parts = parse_url($uri);
        if ($parts === false) {
            $this->fail('Invalid URI: ' . $uri);
        }
        $path = $parts['path'] ?? '/';
        $query = [];
        if (isset($parts['query'])) {
            parse_str($parts['query'], $query);
            $query = Request::sanitizeArray($query);
        }

        if ($this->actingAsAdmin && strtoupper($method) === 'POST') {
            if (!isset($headers['Origin']) && !isset($headers['Referer'])) {
                $headers['Origin'] = $this->appOrigin();
            }
            $omit = $this->omitCsrfOnce;
            $this->omitCsrfOnce = false;
            if (!$omit && !isset($headers['X-CSRF-Token'])) {
                /** @var Session $session */
                $session = Kernel::instance()->container()->get(Session::class);
                $session->start();
                $headers['X-CSRF-Token'] = Csrf::token($session);
            }
        }

        $server = [
            'REQUEST_METHOD' => $method,
            'REQUEST_URI' => $uri,
            'REMOTE_ADDR' => $this->clientIp,
        ];
        if (isset($headers['Content-Type'])) {
            $server['CONTENT_TYPE'] = $headers['Content-Type'];
        }

        $normalizedFiles = [];
        foreach ($files as $key => $file) {
            if (!is_array($file) || !isset($file['tmp_name']) || !is_string($file['tmp_name'])) {
                continue;
            }
            $tmp = $file['tmp_name'];
            $normalizedFiles[$key] = [
                'name' => (string) ($file['name'] ?? basename($tmp)),
                'type' => (string) ($file['type'] ?? ''),
                'tmp_name' => $tmp,
                'error' => (int) ($file['error'] ?? \UPLOAD_ERR_OK),
                'size' => (int) ($file['size'] ?? (is_file($tmp) ? filesize($tmp) : 0)),
            ];
        }

        $request = new Request(
            method: $method,
            path: $path . (isset($parts['query']) ? '?' . $parts['query'] : ''),
            query: $query,
            body: Request::sanitizeArray($body),
            files: $normalizedFiles,
            headers: $headers,
            cookies: $this->cookies,
            server: $server,
            rawBody: $rawBody,
        );

        $response = Kernel::instance()->handle($request);
        return new TestResponse($response, $this);
    }
}
