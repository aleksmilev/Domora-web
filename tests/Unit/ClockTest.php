<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Clock;
use App\Testing\TestCase;
use DateTimeImmutable;
use DateTimeZone;

final class ClockTest extends TestCase
{
    public function testTodaySofiaAcrossUtcMidnight(): void
    {
        $clock = new Clock(new DateTimeImmutable('2026-12-31T22:30:00Z'));
        $this->assertSame('2027-01-01', $clock->todaySofia());
    }

    public function testSummerOffset(): void
    {
        $clock = new Clock(new DateTimeImmutable('2027-07-01T21:30:00Z'));
        $this->assertSame('2027-07-02', $clock->todaySofia());
    }

    public function testNextMidnight(): void
    {
        $clock = new Clock(new DateTimeImmutable('2026-12-24T10:00:00Z'));
        $this->assertSame(
            '2026-12-24T22:00:00+00:00',
            $clock->nextSofiaMidnightUtc()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:sP')
        );
    }

    public function testDateRange(): void
    {
        $clock = new Clock(new DateTimeImmutable('2026-12-24T10:00:00Z'));
        $this->assertSame(
            ['2026-11-30 22:00:00', '2026-12-01 22:00:00'],
            $clock->sofiaDateRangeUtc('2026-12-01', '2026-12-01')
        );
    }
}
