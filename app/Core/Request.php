<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    private static ?self $current = null;

    /** @var array<string, mixed> */
    public array $attributes = [];

    private ?string $lazyRawBody = null;
    private bool $rawBodyResolved = false;

    public static function setCurrent(?self $request): void
    {
        self::$current = $request;
    }

    public static function current(): ?self
    {
        return self::$current;
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, mixed> $files
     * @param array<string, string> $headers
     * @param array<string, string> $cookies
     * @param array<string, mixed> $server
     */
    public function __construct(
        private string $method,
        private string $path,
        private array $query = [],
        private array $body = [],
        private array $files = [],
        private array $headers = [],
        private array $cookies = [],
        private array $server = [],
        private ?string $rawBody = null,
    ) {
        $this->method = strtoupper($method);
        $this->path = self::normalizePath($path);
        $this->headers = self::normalizeHeaders($headers);
        if ($rawBody !== null) {
            $this->lazyRawBody = $rawBody;
            $this->rawBodyResolved = true;
        }
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (!is_string($key) || !is_string($value)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                $headers[$name] = $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE']) && is_string($_SERVER['CONTENT_TYPE'])) {
            $headers['Content-Type'] = $_SERVER['CONTENT_TYPE'];
        }
        if (isset($_SERVER['CONTENT_LENGTH']) && (is_string($_SERVER['CONTENT_LENGTH']) || is_int($_SERVER['CONTENT_LENGTH']))) {
            $headers['Content-Length'] = (string) $_SERVER['CONTENT_LENGTH'];
        }

        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        if (!is_string($uri) || $uri === '') {
            $uri = '/';
        }

        $request = new self(
            method: is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET',
            path: $uri,
            query: self::sanitizeArray($_GET),
            body: self::sanitizeArray($_POST),
            files: $_FILES,
            headers: $headers,
            cookies: self::sanitizeStringMap($_COOKIE),
            server: $_SERVER,
            rawBody: null,
        );
        // php://input is read lazily in json().
        return $request;
    }

    /**
     * Drop keys/values that are not valid UTF-8.
     *
     * @param array<mixed> $input
     * @return array<mixed>
     */
    public static function sanitizeArray(array $input): array
    {
        $out = [];
        foreach ($input as $key => $value) {
            if (is_string($key) && !mb_check_encoding($key, 'UTF-8')) {
                continue;
            }
            if (is_string($value)) {
                if (!mb_check_encoding($value, 'UTF-8')) {
                    continue;
                }
                $out[$key] = $value;
                continue;
            }
            if (is_array($value)) {
                $out[$key] = self::sanitizeArray($value);
                continue;
            }
            $out[$key] = $value;
        }
        return $out;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    /** Clone with a different path (keeps query, body, headers, cookies, attributes). */
    public function withPath(string $path): self
    {
        $clone = new self(
            method: $this->method,
            path: $path,
            query: $this->query,
            body: $this->body,
            files: $this->files,
            headers: $this->headers,
            cookies: $this->cookies,
            server: $this->server,
            rawBody: $this->rawBodyResolved ? $this->lazyRawBody : null,
        );
        $clone->attributes = $this->attributes;
        if (!$this->rawBodyResolved) {
            $clone->rawBodyResolved = false;
            $clone->lazyRawBody = null;
        }
        return $clone;
    }

    public function query(string $k, mixed $d = null): mixed
    {
        return $this->query[$k] ?? $d;
    }

    /** @return array<string, mixed> */
    public function queryAll(): array
    {
        return $this->query;
    }

    public function input(string $k, mixed $d = null): mixed
    {
        return $this->body[$k] ?? $d;
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        $raw = $this->readRawBody();
        if ($raw === null || $raw === '') {
            throw new ValidationException('Невалидни данни.');
        }
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ValidationException('Невалидни данни.');
        }
        if (!is_array($decoded) || array_is_list($decoded)) {
            throw new ValidationException('Невалидни данни.');
        }
        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /** @return array<string, mixed>|null */
    public function file(string $k): ?array
    {
        $file = $this->files[$k] ?? null;
        return is_array($file) ? $file : null;
    }

    public function header(string $name): ?string
    {
        $normalized = strtolower($name);
        foreach ($this->headers as $key => $value) {
            if (strtolower($key) === $normalized) {
                return $value;
            }
        }
        return null;
    }

    public function cookie(string $k): ?string
    {
        $value = $this->cookies[$k] ?? null;
        return is_string($value) ? $value : null;
    }

    /**
     * Client address. Uses REMOTE_ADDR, unless the connection comes from a configured
     * trusted proxy (security.trusted_proxies), in which case the address in
     * security.client_ip_header is used (right-most entry that is not itself a trusted proxy).
     */
    public function ip(): string
    {
        $addr = $this->server['REMOTE_ADDR'] ?? '';
        $addr = is_string($addr) ? $addr : '';

        $proxies = config('security.trusted_proxies', []);
        if (!is_array($proxies) || $proxies === [] || !self::ipInList($addr, $proxies)) {
            return $addr;
        }

        $header = $this->header((string) config('security.client_ip_header', 'X-Forwarded-For'));
        if ($header === null || $header === '') {
            return $addr;
        }
        $parts = array_reverse(array_map('trim', explode(',', $header)));
        foreach ($parts as $candidate) {
            if (filter_var($candidate, FILTER_VALIDATE_IP) === false) {
                return $addr;
            }
            if (!self::ipInList($candidate, $proxies)) {
                return $candidate;
            }
        }
        return $addr;
    }

    /** @param array<mixed> $list entries are IPs or CIDR ranges */
    private static function ipInList(string $ip, array $list): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }
        foreach ($list as $entry) {
            if (!is_string($entry) || $entry === '') {
                continue;
            }
            [$net, $bits] = array_pad(explode('/', $entry, 2), 2, null);
            $netPacked = @inet_pton($net);
            if ($netPacked === false || strlen($netPacked) !== strlen($packed)) {
                continue;
            }
            $maxBits = strlen($packed) * 8;
            $bits = $bits === null ? $maxBits : max(0, min($maxBits, (int) $bits));
            $bytes = intdiv($bits, 8);
            if (substr($packed, 0, $bytes) !== substr($netPacked, 0, $bytes)) {
                continue;
            }
            $rest = $bits % 8;
            if ($rest === 0) {
                return true;
            }
            $mask = (0xFF << (8 - $rest)) & 0xFF;
            if ((ord($packed[$bytes]) & $mask) === (ord($netPacked[$bytes]) & $mask)) {
                return true;
            }
        }
        return false;
    }

    public function isJson(): bool
    {
        $type = $this->header('Content-Type') ?? '';
        return str_contains(strtolower($type), 'application/json');
    }

    /** Raw request body (empty string when none). Used by size-limiting middleware. */
    public function rawBody(): string
    {
        return $this->readRawBody() ?? '';
    }

    private function readRawBody(): ?string
    {
        if (!$this->rawBodyResolved) {
            $this->lazyRawBody = file_get_contents('php://input');
            if ($this->lazyRawBody === false) {
                $this->lazyRawBody = null;
            }
            $this->rawBodyResolved = true;
        }
        return $this->lazyRawBody;
    }

    private static function normalizePath(string $path): string
    {
        $qPos = strpos($path, '?');
        if ($qPos !== false) {
            $path = substr($path, 0, $qPos);
        }
        $decoded = rawurldecode($path);
        if ($decoded === '' || $decoded[0] !== '/') {
            $decoded = '/' . $decoded;
        }
        return $decoded;
    }

    /**
     * @param array<string, string> $headers
     * @return array<string, string>
     */
    private static function normalizeHeaders(array $headers): array
    {
        $out = [];
        foreach ($headers as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $out[$name] = $value;
            }
        }
        return $out;
    }

    /**
     * @param array<mixed> $cookies
     * @return array<string, string>
     */
    private static function sanitizeStringMap(array $cookies): array
    {
        $out = [];
        foreach (self::sanitizeArray($cookies) as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $out[$key] = $value;
            }
        }
        return $out;
    }
}
