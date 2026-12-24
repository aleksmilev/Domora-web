<?php
declare(strict_types=1);

namespace App\Core;

final class RateLimiter
{
    public function __construct(
        private Database $db,
        private Clock $clock,
    ) {
    }

    /**
     * Record a hit and return true while still within the limit (inclusive).
     */
    public function hit(string $bucket, int $limit, int $windowSeconds): bool
    {
        $now = $this->clock->now()->getTimestamp();
        $windowStartTs = intdiv($now, $windowSeconds) * $windowSeconds;
        $windowStart = gmdate('Y-m-d H:i:s', $windowStartTs);

        $this->db->run(
            'INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE hits = hits + 1',
            [$bucket, $windowStart]
        );

        $hits = $this->db->scalar(
            'SELECT hits FROM rate_limits WHERE bucket = ? AND window_start = ?',
            [$bucket, $windowStart]
        );

        return (int) $hits <= $limit;
    }

    public static function ipKey(string $ip): string
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return 'unknown';
        }
        return bin2hex($packed);
    }
}
