<?php
declare(strict_types=1);

namespace App\Services\Seed;

use App\Core\Clock;
use App\Core\Database;
use App\Models\ImageRepository;
use App\Services\Images\ImageProcessor;
use App\Services\Images\ImageStore;
use RuntimeException;

final class SeedImages
{
    /** Kept for DemoSeeder compatibility; hashed storage no longer uses a staging folder. */
    private string $stagingSubdir = 'seed.tmp';

    private ImageProcessor $processor;

    private ImageStore $store;

    private ImageRepository $images;

    public function __construct(
        private Database $db,
        private Clock $clock,
        private string $uploadsDir,
        private string $demoImagesDir,
    ) {
        $tmpDir = rtrim((string) config('paths.storage'), '/') . '/tmp';
        if (!is_dir($tmpDir) && !mkdir($tmpDir, 0750, true) && !is_dir($tmpDir)) {
            throw new RuntimeException('Cannot create storage/tmp for seed images');
        }
        $this->processor = new ImageProcessor($tmpDir);
        $this->store = new ImageStore($this->uploadsDir);
        $this->images = new ImageRepository($this->db, $this->clock);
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

        $processed = $this->processor->process($src);
        $paths = $this->store->store($processed);

        return $this->images->create($paths, $processed, $isCutout);
    }
}
