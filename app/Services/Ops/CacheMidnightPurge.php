<?php
declare(strict_types=1);

namespace App\Services\Ops;

use App\Core\Clock;
use App\Core\PageCache;

final class CacheMidnightPurge
{
    public function __construct(
        private PageCache $cache,
        private Clock $clock,
        private string $markerPath,
    ) {
    }

    /** @return array{purged: bool, date: string} */
    public function run(): array
    {
        $today = $this->clock->todaySofia();
        $last = '';
        if (is_file($this->markerPath)) {
            $raw = @file_get_contents($this->markerPath);
            $last = is_string($raw) ? trim($raw) : '';
        }

        if ($last === $today) {
            return ['purged' => false, 'date' => $today];
        }

        $this->cache->purgeAll();

        $dir = dirname($this->markerPath);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create cache marker directory.');
        }
        if (@file_put_contents($this->markerPath, $today . "\n") === false) {
            throw new \RuntimeException('Cannot write cache last-purge-date marker.');
        }

        return ['purged' => true, 'date' => $today];
    }
}
