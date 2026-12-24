<?php
declare(strict_types=1);

namespace App\Services\Images;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Logger;
use DateInterval;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class ImageCleanup
{
    public function __construct(
        private Database $db,
        private ImageStore $store,
        private Clock $clock,
        private Logger $log,
    ) {
    }

    /**
     * @return array{rows: int, files: int}
     */
    public function run(bool $dryRun): array
    {
        $before = $this->clock->now()->sub(new DateInterval('PT24H'))->format('Y-m-d H:i:s');
        $orderSince = $this->clock->now()->sub(new DateInterval('P2Y'))->format('Y-m-d H:i:s');

        $rowsDeleted = 0;
        $filesDeleted = 0;

        $candidates = $this->unusedOlderThan($before);
        foreach ($candidates as $row) {
            if ($this->protectedByRecentOrder($row, $orderSince)) {
                continue;
            }
            $rowsDeleted++;
            $path = (string) $row['path'];
            $thumb = (string) $row['thumb_path'];
            if (!$dryRun) {
                $this->db->run('DELETE FROM images WHERE id = :id', ['id' => (int) $row['id']]);
            }
            foreach (array_unique([$path, $thumb]) as $rel) {
                if ($rel === '') {
                    continue;
                }
                $full = $this->storeRoot() . '/' . ltrim($rel, '/');
                if (is_file($full)) {
                    $filesDeleted++;
                    if (!$dryRun) {
                        $this->safeDelete($rel);
                    }
                }
            }
        }

        foreach ($this->orphanFiles($before) as $rel) {
            $filesDeleted++;
            if (!$dryRun) {
                $this->safeDelete($rel);
            }
        }

        $this->log->info('image cleanup', [
            'rows' => $rowsDeleted,
            'files' => $filesDeleted,
            'dryRun' => $dryRun,
        ]);

        return ['rows' => $rowsDeleted, 'files' => $filesDeleted];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function unusedOlderThan(string $before): array
    {
        return $this->db->all(
            'SELECT i.*
             FROM images i
             WHERE i.created_at < :before
               AND NOT EXISTS (SELECT 1 FROM categories c WHERE c.image_id = i.id)
               AND NOT EXISTS (SELECT 1 FROM product_images pi WHERE pi.image_id = i.id)
               AND NOT EXISTS (SELECT 1 FROM content_images ci WHERE ci.image_id = i.id)
             ORDER BY i.id',
            ['before' => $before]
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function protectedByRecentOrder(array $row, string $orderSince): bool
    {
        $count = (int) $this->db->scalar(
            'SELECT COUNT(*)
             FROM order_items oi
             INNER JOIN orders o ON o.id = oi.order_id
             WHERE o.created_at >= :since
               AND oi.image_path IS NOT NULL
               AND (oi.image_path = :path OR oi.image_path = :thumb)',
            [
                'since' => $orderSince,
                'path' => (string) $row['path'],
                'thumb' => (string) $row['thumb_path'],
            ]
        );
        return $count > 0;
    }

    /**
     * @return list<string> relative paths
     */
    private function orphanFiles(string $before): array
    {
        $root = $this->storeRoot();
        if (!is_dir($root)) {
            return [];
        }

        /** @var array<string, true> $known */
        $known = [];
        foreach ($this->db->all('SELECT path, thumb_path FROM images') as $row) {
            $known[(string) $row['path']] = true;
            $known[(string) $row['thumb_path']] = true;
        }

        $cutoff = (new \DateTimeImmutable($before, new \DateTimeZone('UTC')))->getTimestamp();
        $orphans = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $name = $file->getFilename();
            if ($name === '.htaccess') {
                continue;
            }
            $full = $file->getPathname();
            $rel = ltrim(str_replace('\\', '/', substr($full, strlen($root))), '/');
            if ($rel === '' || isset($known[$rel])) {
                continue;
            }
            $mtime = $file->getMTime();
            if ($mtime === false || $mtime >= $cutoff) {
                continue;
            }
            $orphans[] = $rel;
        }

        return $orphans;
    }

    private function safeDelete(string $rel): void
    {
        try {
            $this->store->delete($rel);
        } catch (\InvalidArgumentException) {
            // Ignore paths outside the allowed patterns.
        }
    }

    private function storeRoot(): string
    {
        return $this->store->uploadsDir();
    }
}
