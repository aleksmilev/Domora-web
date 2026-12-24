<?php
declare(strict_types=1);

namespace App\Services\Images;

use App\Core\ValidationException;
use GdImage;

final class ImageProcessor
{
    private const MAX_PIXELS = 30_000_000;

    private const MAX_SIDE = 12_000;

    private const LARGE_MAX = 1400;

    private const CARD_MAX_WIDTH = 480;

    private const LARGE_QUALITY = 82;

    private const CARD_QUALITY = 75;

    private const MSG_TYPE = 'Изберете JPG, PNG, WebP или AVIF изображение.';

    private const MSG_SIZE = 'Максималният размер на файла е 15 MB.';

    private const MSG_BROKEN = 'Файлът не може да бъде прочетен като изображение.';

    private const MSG_PIXELS = 'Изображението е твърде голямо. Максимум 30 мегапиксела.';

    public function __construct(
        private string $tmpDir,
        private int $maxBytes = 15728640,
        private bool $forceJpeg = false,
    ) {
    }

    /**
     * @return array{mime: string, ext: string}
     */
    public static function outputFormat(): array
    {
        if (function_exists('imagewebp')) {
            $info = gd_info();
            if (!empty($info['WebP Support'])) {
                return ['mime' => 'image/webp', 'ext' => 'webp'];
            }
        }

        return ['mime' => 'image/jpeg', 'ext' => 'jpg'];
    }

    public function process(string $path): ProcessedImage
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new ValidationException(self::MSG_BROKEN, 'file');
        }

        $size = filesize($path);
        if ($size === false || $size > $this->maxBytes) {
            throw new ValidationException(self::MSG_SIZE, 'file');
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo === false) {
            throw new ValidationException(self::MSG_BROKEN, 'file');
        }
        $mime = finfo_file($finfo, $path);
        finfo_close($finfo);
        if (!is_string($mime) || !$this->isAcceptedMime($mime)) {
            throw new ValidationException(self::MSG_TYPE, 'file');
        }

        $info = @getimagesize($path);
        if ($info === false) {
            throw new ValidationException(self::MSG_BROKEN, 'file');
        }
        $srcW = (int) $info[0];
        $srcH = (int) $info[1];
        if ($srcW < 1 || $srcH < 1) {
            throw new ValidationException(self::MSG_BROKEN, 'file');
        }
        if ($srcW > self::MAX_SIDE || $srcH > self::MAX_SIDE || ($srcW * $srcH) > self::MAX_PIXELS) {
            throw new ValidationException(self::MSG_PIXELS, 'file');
        }

        $image = $this->decode($path, $mime);
        if ($image === null) {
            throw new ValidationException(self::MSG_BROKEN, 'file');
        }

        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
            if ($orientation >= 2 && $orientation <= 8) {
                $image = $this->applyOrientation($image, $orientation);
            }
        }

        $srcW = imagesx($image);
        $srcH = imagesy($image);

        [$largeW, $largeH] = $this->fitLongest($srcW, $srcH, self::LARGE_MAX);
        [$cardW, $cardH] = $this->fitWidth($srcW, $srcH, self::CARD_MAX_WIDTH);

        $format = $this->forceJpeg
            ? ['mime' => 'image/jpeg', 'ext' => 'jpg']
            : self::outputFormat();

        $large = $this->resample($image, $srcW, $srcH, $largeW, $largeH, $format['mime']);
        $card = $this->resample($image, $srcW, $srcH, $cardW, $cardH, $format['mime']);
        imagedestroy($image);

        $largeTmp = $this->tempPath($format['ext']);
        $thumbTmp = $this->tempPath($format['ext']);
        $this->encode($large, $largeTmp, $format['mime'], self::LARGE_QUALITY);
        $this->encode($card, $thumbTmp, $format['mime'], self::CARD_QUALITY);
        imagedestroy($large);
        imagedestroy($card);

        $bytes = filesize($largeTmp);
        if ($bytes === false) {
            @unlink($largeTmp);
            @unlink($thumbTmp);
            throw new ValidationException(self::MSG_BROKEN, 'file');
        }

        return new ProcessedImage(
            $largeTmp,
            $thumbTmp,
            $largeW,
            $largeH,
            $cardW,
            $cardH,
            $format['mime'],
            $format['ext'],
            $bytes,
        );
    }

    private function isAcceptedMime(string $mime): bool
    {
        return match ($mime) {
            'image/jpeg', 'image/png', 'image/webp' => true,
            'image/avif' => $this->avifSupported(),
            default => false,
        };
    }

    private function avifSupported(): bool
    {
        if (!function_exists('imagecreatefromavif')) {
            return false;
        }
        $info = gd_info();
        return !empty($info['AVIF Support']);
    }

    private function decode(string $path, string $mime): ?GdImage
    {
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            'image/avif' => function_exists('imagecreatefromavif') ? @imagecreatefromavif($path) : false,
            default => false,
        };

        return $image instanceof GdImage ? $image : null;
    }

    private function applyOrientation(GdImage $image, int $orientation): GdImage
    {
        switch ($orientation) {
            case 2:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                return $image;
            case 3:
                $rotated = imagerotate($image, 180, 0);
                imagedestroy($image);
                return $rotated instanceof GdImage ? $rotated : $image;
            case 4:
                imageflip($image, IMG_FLIP_VERTICAL);
                return $image;
            case 5:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                $rotated = imagerotate($image, 270, 0);
                imagedestroy($image);
                return $rotated instanceof GdImage ? $rotated : $image;
            case 6:
                $rotated = imagerotate($image, 270, 0);
                imagedestroy($image);
                return $rotated instanceof GdImage ? $rotated : $image;
            case 7:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                $rotated = imagerotate($image, 90, 0);
                imagedestroy($image);
                return $rotated instanceof GdImage ? $rotated : $image;
            case 8:
                $rotated = imagerotate($image, 90, 0);
                imagedestroy($image);
                return $rotated instanceof GdImage ? $rotated : $image;
            default:
                return $image;
        }
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function fitLongest(int $width, int $height, int $maxLongest): array
    {
        $longest = max($width, $height);
        if ($longest <= $maxLongest) {
            return [$width, $height];
        }
        $scale = $maxLongest / $longest;

        return [
            max(1, (int) round($width * $scale)),
            max(1, (int) round($height * $scale)),
        ];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function fitWidth(int $width, int $height, int $maxWidth): array
    {
        if ($width <= $maxWidth) {
            return [$width, $height];
        }
        $scale = $maxWidth / $width;

        return [
            $maxWidth,
            max(1, (int) round($height * $scale)),
        ];
    }

    private function resample(
        GdImage $source,
        int $srcW,
        int $srcH,
        int $dstW,
        int $dstH,
        string $outMime,
    ): GdImage {
        $dst = imagecreatetruecolor($dstW, $dstH);
        if ($dst === false) {
            throw new ValidationException(self::MSG_BROKEN, 'file');
        }

        if ($outMime === 'image/jpeg') {
            $white = imagecolorallocate($dst, 255, 255, 255);
            if ($white !== false) {
                imagefill($dst, 0, 0, $white);
            }
            imagealphablending($dst, true);
        } else {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            if ($transparent !== false) {
                imagefilledrectangle($dst, 0, 0, $dstW, $dstH, $transparent);
            }
        }

        imagecopyresampled($dst, $source, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

        return $dst;
    }

    private function encode(GdImage $image, string $path, string $mime, int $quality): void
    {
        $ok = match ($mime) {
            'image/webp' => imagewebp($image, $path, $quality),
            'image/jpeg' => imagejpeg($image, $path, $quality),
            default => false,
        };
        if ($ok === false || !is_file($path)) {
            throw new ValidationException(self::MSG_BROKEN, 'file');
        }
    }

    private function tempPath(string $ext): string
    {
        $path = rtrim($this->tmpDir, '/') . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
        return $path;
    }
}
