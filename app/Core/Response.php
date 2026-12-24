<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        private string $body = '',
        private int $status = 200,
        private array $headers = [],
    ) {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, [
            'Content-Type' => 'text/html; charset=utf-8',
        ]);
    }

    /** @param array<string, mixed> $data */
    public static function json(array $data, int $status = 200): self
    {
        $body = json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
        return new self($body, $status, [
            'Content-Type' => 'application/json; charset=utf-8',
        ]);
    }

    /** @param array<string, mixed> $data */
    public static function ok(array $data = []): self
    {
        return self::json(['ok' => true, 'data' => $data]);
    }

    public static function error(string $message, int $status, string $code, ?string $field = null): self
    {
        $payload = [
            'ok' => false,
            'error' => $message,
            'code' => $code,
        ];
        if ($field !== null) {
            $payload['field'] = $field;
        }
        return self::json($payload, $status);
    }

    /** @param array<string, mixed> $data */
    public static function errorWithData(
        string $message,
        int $status,
        string $code,
        array $data,
        ?string $field = null,
    ): self {
        $payload = [
            'ok' => false,
            'error' => $message,
            'code' => $code,
            'data' => $data,
        ];
        if ($field !== null) {
            $payload['field'] = $field;
        }
        return self::json($payload, $status);
    }

    public static function redirect(string $url, int $status = 302): self
    {
        return new self('', $status, [
            'Location' => $url,
        ]);
    }

    public function withHeader(string $n, string $v): self
    {
        $headers = $this->headers;
        $headers[$n] = $v;
        return new self($this->body, $this->status, $headers);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value, true);
        }
        echo $this->body;
    }
}
