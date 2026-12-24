<?php
declare(strict_types=1);

namespace App\Core;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

final class Clock
{
    private ?DateTimeImmutable $fixedNow;

    public function __construct(?DateTimeImmutable $fixedNow = null)
    {
        $this->fixedNow = $fixedNow;
    }

    public function now(): DateTimeImmutable
    {
        if ($this->fixedNow !== null) {
            return $this->fixedNow->setTimezone(new DateTimeZone('UTC'));
        }
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public function nowDb(): string
    {
        return $this->now()->format('Y-m-d H:i:s');
    }

    public function todaySofia(): string
    {
        return $this->now()
            ->setTimezone(new DateTimeZone('Europe/Sofia'))
            ->format('Y-m-d');
    }

    public function nextSofiaMidnightUtc(): DateTimeImmutable
    {
        $sofia = new DateTimeZone('Europe/Sofia');
        $todaySofia = $this->now()->setTimezone($sofia)->format('Y-m-d');
        $nextMidnightSofia = new DateTimeImmutable($todaySofia . ' 00:00:00', $sofia);
        $nextMidnightSofia = $nextMidnightSofia->add(new DateInterval('P1D'));
        return $nextMidnightSofia->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function sofiaDateRangeUtc(string $from, string $to): array
    {
        $sofia = new DateTimeZone('Europe/Sofia');
        $startSofia = new DateTimeImmutable($from . ' 00:00:00', $sofia);
        $endExclusiveSofia = (new DateTimeImmutable($to . ' 00:00:00', $sofia))->add(new DateInterval('P1D'));
        $utc = new DateTimeZone('UTC');
        return [
            $startSofia->setTimezone($utc)->format('Y-m-d H:i:s'),
            $endExclusiveSofia->setTimezone($utc)->format('Y-m-d H:i:s'),
        ];
    }
}
