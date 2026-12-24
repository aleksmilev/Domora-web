<?php
declare(strict_types=1);

namespace App\Services\Images;

final readonly class ProcessedImage
{
    public function __construct(
        public string $largeTmp,
        public string $thumbTmp,
        public int $width,
        public int $height,
        public int $thumbWidth,
        public int $thumbHeight,
        public string $mime,
        public string $ext,
        public int $bytes,
    ) {
    }
}
