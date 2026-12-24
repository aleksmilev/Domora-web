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
