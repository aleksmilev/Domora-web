<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Request;
use App\Core\ValidationException;
use App\Testing\TestCase;

final class RequestTest extends TestCase
{
    public function testPathIsDecodedAndQueryStripped(): void
    {
        $request = new Request('GET', '/category/%D0%BC?x=1');
        $this->assertSame('/category/м', $request->path());
    }

    public function testIpIgnoresForwardedHeaderWithoutTrustedProxy(): void
    {
        $request = new Request('GET', '/', headers: ['X-Forwarded-For' => '9.9.9.9'], server: ['REMOTE_ADDR' => '203.0.113.5']);
        $this->assertSame('203.0.113.5', $request->ip());
    }

    public function testIpUsesForwardedHeaderBehindTrustedProxy(): void
    {
        $config = \App\Core\Config::instance();
        $config->set('security.trusted_proxies', ['203.0.113.0/24']);
        try {
            $viaProxy = new Request('GET', '/', headers: ['X-Forwarded-For' => '198.51.100.7, 203.0.113.9'], server: ['REMOTE_ADDR' => '203.0.113.5']);
            $this->assertSame('198.51.100.7', $viaProxy->ip());

            $spoofed = new Request('GET', '/', headers: ['X-Forwarded-For' => '198.51.100.7'], server: ['REMOTE_ADDR' => '192.0.2.1']);
            $this->assertSame('192.0.2.1', $spoofed->ip());

            $garbage = new Request('GET', '/', headers: ['X-Forwarded-For' => 'not-an-ip'], server: ['REMOTE_ADDR' => '203.0.113.5']);
            $this->assertSame('203.0.113.5', $garbage->ip());
        } finally {
            $config->set('security.trusted_proxies', []);
        }
    }

    public function testHeaderLookupIsCaseInsensitive(): void
    {
        $request = new Request('GET', '/', headers: ['X-CSRF-Token' => 'a']);
        $this->assertSame('a', $request->header('x-csrf-token'));
    }

    public function testJsonRejectsArrayPayload(): void
    {
        $request = new Request('POST', '/api', rawBody: '[1,2]');
        $this->assertThrows(ValidationException::class, static function () use ($request): void {
            $request->json();
        });
    }

    public function testInvalidUtf8QueryIsDropped(): void
    {
        $sanitized = Request::sanitizeArray(['q' => "\xff\xfe", 'ok' => 'yes']);
        $this->assertNull($sanitized['q'] ?? null);
        $this->assertSame('yes', $sanitized['ok'] ?? null);
        $this->assertFalse(array_key_exists('q', $sanitized));
    }
}
