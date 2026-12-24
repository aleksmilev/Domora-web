<?php
declare(strict_types=1);

namespace App\Services\Images;

final class ImageStore
{
    private const PATH_PATTERN = '#^[0-9a-f]{2}/[0-9a-f]{32}(-480)?\.(webp|jpg)$#';

    private const SEED_PATTERN = '#^seed/.+#';

    public function __construct(private string $uploadsDir)
    {
        $this->uploadsDir = rtrim($uploadsDir, '/');
    }

    public function uploadsDir(): string
    {
        return $this->uploadsDir;
    }

    /**
     * @return array{path: string, thumbPath: string}
     */
    public function store(ProcessedImage $p): array
    {
        $hex = bin2hex(random_bytes(16));
        $folder = substr($hex, 0, 2);
        $dir = $this->uploadsDir . '/' . $folder;
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create upload folder: ' . $dir);
        }

        $path = $folder . '/' . $hex . '.' . $p->ext;
        $thumbPath = $folder . '/' . $hex . '-480.' . $p->ext;

        $this->placeFile($p->largeTmp, $this->uploadsDir . '/' . $path);
        $this->placeFile($p->thumbTmp, $this->uploadsDir . '/' . $thumbPath);

        return ['path' => $path, 'thumbPath' => $thumbPath];
    }

    public function delete(string $path): void
    {
        if (
            preg_match(self::PATH_PATTERN, $path) !== 1
            && preg_match(self::SEED_PATTERN, $path) !== 1
        ) {
            throw new \InvalidArgumentException('Refusing to delete unsafe upload path.');
        }

        $full = $this->uploadsDir . '/' . ltrim($path, '/');
        $realUploads = realpath($this->uploadsDir);
        $realFile = realpath($full);
        if ($realUploads === false || $realFile === false) {
            return;
        }
        if (!str_starts_with($realFile, $realUploads . DIRECTORY_SEPARATOR)) {
            throw new \InvalidArgumentException('Refusing to delete path outside uploads.');
        }
        if (is_file($realFile)) {
            @unlink($realFile);
        }
    }

    private function placeFile(string $tmp, string $dest): void
    {
        if (!is_file($tmp)) {
            throw new \RuntimeException('Processed temp file missing: ' . $tmp);
        }

        if (!@rename($tmp, $dest)) {
            if (!@copy($tmp, $dest)) {
                throw new \RuntimeException('Cannot store upload file: ' . $dest);
            }
            @unlink($tmp);
        }

        chmod($dest, 0644);
    }
}
