<?php
declare(strict_types=1);

namespace App\Testing;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Kernel;
use App\Core\Request;
use App\Core\Session;
use DateTimeImmutable;
use DateTimeZone;

abstract class HttpTestCase extends DatabaseTestCase
{
    /** @var array<string, string> */
    private array $cookies = [];

    private string $clientIp = '127.0.0.1';

    public function setUp(): void
    {
        // Fresh kernel each HTTP test so routes like /_boom do not leak.
        new Kernel();
        parent::setUp();
        $this->clientIp = '127.0.0.1';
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
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     */
    private function call(
        string $method,
        string $uri,
        array $body = [],
        array $headers = [],
        ?string $rawBody = null,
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

        $server = [
            'REQUEST_METHOD' => $method,
            'REQUEST_URI' => $uri,
            'REMOTE_ADDR' => $this->clientIp,
        ];
        if (isset($headers['Content-Type'])) {
            $server['CONTENT_TYPE'] = $headers['Content-Type'];
        }

        $request = new Request(
            method: $method,
            path: $path . (isset($parts['query']) ? '?' . $parts['query'] : ''),
            query: $query,
            body: Request::sanitizeArray($body),
            files: [],
            headers: $headers,
            cookies: $this->cookies,
            server: $server,
            rawBody: $rawBody,
        );

        $response = Kernel::instance()->handle($request);
        return new TestResponse($response, $this);
    }
}
