<?php
declare(strict_types=1);

namespace App\Services\Seed;

use App\Core\Clock;
use App\Core\Database;
use RuntimeException;

final class SeedImages
{
    private string $stagingSubdir = 'seed.tmp';

    public function __construct(
        private Database $db,
        private Clock $clock,
        private string $uploadsDir,
        private string $demoImagesDir,
    ) {
    }

    public function setStagingSubdir(string $subdir): void
    {
        $this->stagingSubdir = $subdir;
    }

    public function import(string $demoFile, bool $isCutout): int
    {
        $src = $this->demoImagesDir . '/' . $demoFile . '.jpg';
        if (!is_file($src)) {
            throw new RuntimeException('Demo image not found: ' . $src);
        }

        $stagingDir = $this->uploadsDir . '/' . $this->stagingSubdir;
        if (!is_dir($stagingDir) && !mkdir($stagingDir, 0755, true) && !is_dir($stagingDir)) {
            throw new RuntimeException('Cannot create staging dir: ' . $stagingDir);
        }

        $destName = $demoFile . '.jpg';
        $stagingPath = $stagingDir . '/' . $destName;
        if (!copy($src, $stagingPath)) {
            throw new RuntimeException('Cannot copy image to ' . $stagingPath);
        }

        $info = @getimagesize($stagingPath);
        if ($info === false) {
            throw new RuntimeException('Cannot read image dimensions: ' . $stagingPath);
        }
        $width = (int) $info[0];
        $height = (int) $info[1];
        $bytes = (int) filesize($stagingPath);
        $mime = $info['mime'] ?? 'image/jpeg';

        $relative = 'seed/' . $destName;
        return $this->db->insert(
            'INSERT INTO images (
                path, thumb_path, width, height, thumb_width, thumb_height,
                bytes, mime, is_cutout, created_at
             ) VALUES (
                :path, :thumb, :w, :h, :tw, :th, :bytes, :mime, :cutout, :at
             )',
            [
                'path' => $relative,
                'thumb' => $relative,
                'w' => $width,
                'h' => $height,
                'tw' => $width,
                'th' => $height,
                'bytes' => $bytes,
                'mime' => $mime,
                'cutout' => $isCutout ? 1 : 0,
                'at' => $this->clock->nowDb(),
            ]
        );
    }
}
