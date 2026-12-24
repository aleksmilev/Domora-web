<?php
declare(strict_types=1);

namespace App\Testing;

use App\Core\Response;

final class TestResponse
{
    /** @param array<string, string> $cookies */
    public function __construct(
        private Response $response,
        private TestCase $test,
        private array $cookies = [],
    ) {
    }

    public function assertStatus(int $status): self
    {
        $this->test->assertSame($status, $this->response->status(), 'Unexpected status');
        return $this;
    }

    public function assertSee(string $text): self
    {
        $this->test->assertStringContains($text, $this->response->body());
        return $this;
    }

    public function assertDontSee(string $text): self
    {
        $this->test->assertStringNotContains($text, $this->response->body());
        return $this;
    }

    public function header(string $name): ?string
    {
        foreach ($this->response->headers() as $headerName => $headerValue) {
            if (strcasecmp($headerName, $name) === 0) {
                return $headerValue;
            }
        }
        return null;
    }

    public function assertHeader(string $name, ?string $value = null): self
    {
        $found = null;
        foreach ($this->response->headers() as $headerName => $headerValue) {
            if (strcasecmp($headerName, $name) === 0) {
                $found = $headerValue;
                break;
            }
        }
        if ($value === null) {
            $this->test->assertTrue($found !== null, "Missing header {$name}");
        } else {
            $this->test->assertSame($value, $found, "Header {$name}");
        }
        return $this;
    }

    public function assertRedirect(string $location): self
    {
        $this->test->assertTrue(
            in_array($this->response->status(), [301, 302, 303, 307, 308], true),
            'Expected redirect status'
        );
        $this->assertHeader('Location', $location);
        return $this;
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        try {
            $decoded = json_decode($this->response->body(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $this->test->fail('Response is not JSON: ' . $e->getMessage());
        }
        if (!is_array($decoded)) {
            $this->test->fail('JSON response must be an object or array.');
        }
        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    public function assertJsonPath(string $dotPath, mixed $expected): self
    {
        $data = $this->json();
        $value = $data;
        foreach (explode('.', $dotPath) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                $this->test->fail("JSON path {$dotPath} not found.");
            }
            $value = $value[$segment];
        }
        $this->test->assertSame($expected, $value, "JSON path {$dotPath}");
        return $this;
    }

    public function body(): string
    {
        return $this->response->body();
    }

    public function cookie(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
    }

    public function response(): Response
    {
        return $this->response;
    }
}
