<?php
declare(strict_types=1);

namespace App\Services\Ops;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Logger;
use DateInterval;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class Prune
{
    /**
     * @param array{
     *   sessions?: string,
     *   logs?: string,
     *   tmp?: string,
     *   mail?: string,
     *   cache?: string
     * } $paths
     */
    public function __construct(
        private Database $db,
        private Clock $clock,
        private array $paths,
        private int $orderRetentionYears,
        private Logger $log,
    ) {
    }

    /** @return array<string, int> */
    public function run(): array
    {
        $counts = [
            'login_attempts' => $this->pruneLoginAttempts(),
            'rate_limits' => $this->pruneRateLimits(),
            'sessions' => $this->pruneSessions(),
            'logs' => $this->pruneLogs(),
            'tmp' => $this->pruneTmp(),
            'mail' => $this->pruneMail(),
            'order_ip' => $this->pruneOrderIp(),
            'order_anonymize' => $this->anonymizeOrders(),
            'audit_log' => $this->pruneAuditLog(),
        ];

        $this->log->info('prune ok', $counts);
        return $counts;
    }

    private function pruneLoginAttempts(): int
    {
        $before = $this->clock->now()->sub(new DateInterval('P30D'))->format('Y-m-d H:i:s');
        return $this->db->run(
            'DELETE FROM login_attempts WHERE created_at < :before',
            ['before' => $before]
        );
    }

    private function pruneRateLimits(): int
    {
        $before = $this->clock->now()->sub(new DateInterval('P2D'))->format('Y-m-d H:i:s');
        return $this->db->run(
            'DELETE FROM rate_limits WHERE window_start < :before',
            ['before' => $before]
        );
    }

    private function pruneSessions(): int
    {
        $dir = $this->paths['sessions'] ?? '';
        if ($dir === '' || !is_dir($dir)) {
            return 0;
        }
        $cutoff = $this->clock->now()->getTimestamp() - (13 * 3600);
        $deleted = 0;
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (!is_file($path)) {
                continue;
            }
            $mtime = filemtime($path);
            if ($mtime === false || $mtime >= $cutoff) {
                continue;
            }
            if (@unlink($path)) {
                $deleted++;
            }
        }
        return $deleted;
    }

    private function pruneLogs(): int
    {
        $dir = $this->paths['logs'] ?? '';
        if ($dir === '' || !is_dir($dir)) {
            return 0;
        }
        $cutoff = $this->clock->now()->getTimestamp() - (30 * 86400);
        $deleted = 0;
        foreach (glob($dir . '/app-*.log') ?: [] as $path) {
            if (!is_file($path)) {
                continue;
            }
            $mtime = filemtime($path);
            if ($mtime === false || $mtime >= $cutoff) {
                continue;
            }
            if (@unlink($path)) {
                $deleted++;
            }
        }
        return $deleted;
    }

    private function pruneTmp(): int
    {
        $deleted = 0;
        $tmp = $this->paths['tmp'] ?? '';
        if ($tmp !== '' && is_dir($tmp)) {
            $cutoff = $this->clock->now()->getTimestamp() - 86400;
            foreach ($this->listFilesRecursive($tmp) as $path) {
                $mtime = filemtime($path);
                if ($mtime === false || $mtime >= $cutoff) {
                    continue;
                }
                if (@unlink($path)) {
                    $deleted++;
                }
            }
        }

        $cache = $this->paths['cache'] ?? '';
        if ($cache !== '' && is_dir($cache)) {
            foreach (scandir($cache) ?: [] as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                if (!str_starts_with($item, 'pages.old-')) {
                    continue;
                }
                $path = $cache . '/' . $item;
                if (is_dir($path)) {
                    $this->deleteTree($path);
                    if (!is_dir($path)) {
                        $deleted++;
                    }
                } elseif (is_file($path) && @unlink($path)) {
                    $deleted++;
                }
            }
        }

        return $deleted;
    }

    private function pruneMail(): int
    {
        $dir = $this->paths['mail'] ?? '';
        if ($dir === '' || !is_dir($dir)) {
            return 0;
        }
        $cutoff = $this->clock->now()->getTimestamp() - (7 * 86400);
        $deleted = 0;
        foreach (glob($dir . '/*.eml') ?: [] as $path) {
            if (!is_file($path)) {
                continue;
            }
            $mtime = filemtime($path);
            if ($mtime === false || $mtime >= $cutoff) {
                continue;
            }
            if (@unlink($path)) {
                $deleted++;
            }
        }
        return $deleted;
    }

    private function pruneOrderIp(): int
    {
        $before = $this->clock->now()->sub(new DateInterval('P90D'))->format('Y-m-d H:i:s');
        return $this->db->run(
            'UPDATE orders SET ip = NULL WHERE ip IS NOT NULL AND created_at < :before',
            ['before' => $before]
        );
    }

    private function anonymizeOrders(): int
    {
        $years = max(1, $this->orderRetentionYears);
        $before = $this->clock->now()
            ->sub(new DateInterval('P' . $years . 'Y'))
            ->format('Y-m-d H:i:s');
        $now = $this->clock->nowDb();

        return $this->db->run(
            "UPDATE orders SET
                customer_name = '[анонимизирано]',
                phone = '',
                email = '',
                city = '',
                postal_code = '',
                address = '',
                notes = '',
                admin_note = '',
                anonymized_at = :now
             WHERE anonymized_at IS NULL AND created_at < :before",
            ['now' => $now, 'before' => $before]
        );
    }

    private function pruneAuditLog(): int
    {
        $before = $this->clock->now()->sub(new DateInterval('P2Y'))->format('Y-m-d H:i:s');
        return $this->db->run(
            'DELETE FROM audit_log WHERE created_at < :before',
            ['before' => $before]
        );
    }

    /** @return list<string> */
    private function listFilesRecursive(string $dir): array
    {
        $out = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $out[] = $file->getPathname();
            }
        }
        return $out;
    }

    private function deleteTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        // Leftover pages.old-* trees may contain dirs owned by another user (e.g. nobody).
        $items = @scandir($dir);
        if ($items === false) {
            $this->log->warning('prune: cannot read directory', ['path' => $dir]);
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->deleteTree($path);
            } else {
                @unlink($path);
            }
        }
        if (!@rmdir($dir) && is_dir($dir)) {
            $this->log->warning('prune: cannot remove directory', ['path' => $dir]);
        }
    }
}
