<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Core\RateLimiter;
use App\Testing\DatabaseTestCase;
use DateTimeImmutable;
use DateTimeZone;

final class RateLimiterTest extends DatabaseTestCase
{
    public function testAllowsUpToLimit(): void
    {
        $limiter = new RateLimiter($this->db(), new Clock(
            new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'))
        ));

        $this->assertTrue($limiter->hit('test:allow', 3, 60));
        $this->assertTrue($limiter->hit('test:allow', 3, 60));
        $this->assertTrue($limiter->hit('test:allow', 3, 60));
        $this->assertFalse($limiter->hit('test:allow', 3, 60));
    }

    public function testWindowResets(): void
    {
        $start = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'));
        $limiter = new RateLimiter($this->db(), new Clock($start));

        $this->assertTrue($limiter->hit('test:window', 3, 60));
        $this->assertTrue($limiter->hit('test:window', 3, 60));
        $this->assertTrue($limiter->hit('test:window', 3, 60));
        $this->assertFalse($limiter->hit('test:window', 3, 60));

        $later = new RateLimiter($this->db(), new Clock($start->modify('+60 seconds')));
        $this->assertTrue($later->hit('test:window', 3, 60));
    }

    public function testIpKey(): void
    {
        $this->assertSame('7f000001', RateLimiter::ipKey('127.0.0.1'));
        $this->assertSame('unknown', RateLimiter::ipKey('not-an-ip'));
    }
}
