<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Response;
use App\Testing\TestCase;

final class ResponseTest extends TestCase
{
    public function testJsonResponseKeepsCyrillic(): void
    {
        $body = Response::ok(['a' => 'Нова'])->body();
        $this->assertStringContains('Нова', $body);
    }

    public function testErrorShape(): void
    {
        $decoded = json_decode(
            Response::error('Х', 422, 'validation', 'name')->body(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $this->assertSame([
            'ok' => false,
            'error' => 'Х',
            'code' => 'validation',
            'field' => 'name',
        ], $decoded);
    }
}
