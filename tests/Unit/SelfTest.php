<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Testing\TestCase;

final class SelfTest extends TestCase
{
    public function testAssertSamePasses(): void
    {
        $this->assertSame(1, 1);
    }

    public function testAssertThrowsCatches(): void
    {
        $this->assertThrows(\RuntimeException::class, static function (): void {
            throw new \RuntimeException('x');
        }, 'x');
    }

    public function testFailureIsReported(): void
    {
        if (getenv('DOMORA_SELFTEST_FAIL')) {
            $this->assertSame(1, 2);
        }
        $this->assertTrue(true);
    }
}
