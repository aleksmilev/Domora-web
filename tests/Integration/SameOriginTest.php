<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Kernel;
use App\Core\Response;
use App\Testing\HttpTestCase;

final class SameOriginTest extends HttpTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        $router = Kernel::instance()->router();
        $ok = static fn (): Response => Response::ok(['pong' => true]);

        // Under /api/ so Kernel maps HttpException to JSON (same as real quote/order routes).
        $router->post('/api/_test/same-origin', $ok, ['sameOrigin', 'json:16384']);
        $router->post('/api/_test/json-body', $ok, ['json:16384']);
    }

    public function testForeignOriginRejected(): void
    {
        $response = $this->postJson('/api/_test/same-origin', ['a' => 1], [
            'Origin' => 'https://evil.example',
        ]);
        $response->assertStatus(403);
        $this->assertSame('origin', $response->json()['code'] ?? null);
        $this->assertSame(
            'Невалидна заявка. Презаредете страницата.',
            $response->json()['error'] ?? null
        );
    }

    public function testSameOriginAccepted(): void
    {
        $origin = $this->appOrigin();
        $response = $this->postJson('/api/_test/same-origin', ['a' => 1], [
            'Origin' => $origin,
        ]);
        $response->assertStatus(200);
        $this->assertTrue(($response->json()['ok'] ?? false) === true);
    }

    public function testRefererFallback(): void
    {
        $origin = $this->appOrigin();
        $response = $this->postJson('/api/_test/same-origin', ['a' => 1], [
            'Referer' => $origin . '/product/pocket',
        ]);
        $response->assertStatus(200);
        $this->assertTrue(($response->json()['ok'] ?? false) === true);
    }

    public function testMissingOriginAndRefererRejected(): void
    {
        $response = $this->postJson('/api/_test/same-origin', ['a' => 1]);
        $response->assertStatus(403);
        $this->assertSame('origin', $response->json()['code'] ?? null);
    }

    public function testNonJsonRejected(): void
    {
        $response = $this->post('/api/_test/json-body', ['a' => 1], [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Origin' => $this->appOrigin(),
        ]);
        $response->assertStatus(422);
        $this->assertSame('Невалидни данни.', $response->json()['error'] ?? null);
    }

    public function testTooLarge(): void
    {
        $payload = ['blob' => str_repeat('x', 40 * 1024)];
        $response = $this->postJson('/api/_test/json-body', $payload, [
            'Origin' => $this->appOrigin(),
        ]);
        $response->assertStatus(413);
        $this->assertSame('too_large', $response->json()['code'] ?? null);
    }

    private function appOrigin(): string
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
}
