<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\ValidationException;
use App\Services\Images\ImageProcessor;
use App\Testing\TestCase;

final class ImageProcessorTest extends TestCase
{
    private string $tmpDir = '';

    private string $fixturesDir = '';

    public function setUp(): void
    {
        parent::setUp();
        $this->fixturesDir = APP_ROOT . '/tests/fixtures/images';
        $this->tmpDir = sys_get_temp_dir() . '/domora-img-' . bin2hex(random_bytes(4));
        if (!mkdir($this->tmpDir, 0755, true) && !is_dir($this->tmpDir)) {
            $this->fail('Cannot create tmp dir');
        }
    }

    public function tearDown(): void
    {
        if ($this->tmpDir !== '' && is_dir($this->tmpDir)) {
            foreach (glob($this->tmpDir . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->tmpDir);
        }
        parent::tearDown();
    }

    public function testLandscapeResized(): void
    {
        $processor = new ImageProcessor($this->tmpDir);
        $result = $processor->process($this->fixturesDir . '/landscape.jpg');

        $this->assertSame(1400, $result->width);
        $this->assertSame(933, $result->height);
        $this->assertSame(480, $result->thumbWidth);
        $this->assertSame(320, $result->thumbHeight);
        $fmt = ImageProcessor::outputFormat();
        $this->assertSame($fmt['mime'], $result->mime);
        $this->assertSame($fmt['ext'], $result->ext);
        if (self::webpSupported()) {
            $this->assertSame('image/webp', $result->mime);
        }
        $this->assertTrue(is_file($result->largeTmp));
        $this->assertTrue(is_file($result->thumbTmp));
        $this->assertTrue($result->bytes > 0);
        $this->assertSame($result->bytes, (int) filesize($result->largeTmp));
    }

    public function testNoUpscale(): void
    {
        $src = $this->tmpDir . '/small.jpg';
        $im = imagecreatetruecolor(800, 600);
        $c = imagecolorallocate($im, 10, 10, 10);
        imagefill($im, 0, 0, $c);
        imagejpeg($im, $src, 90);
        imagedestroy($im);

        $result = (new ImageProcessor($this->tmpDir))->process($src);
        $this->assertSame(800, $result->width);
        $this->assertSame(600, $result->height);
        $this->assertSame(480, $result->thumbWidth);
        $this->assertSame(360, $result->thumbHeight);
    }

    public function testTransparentPngKeepsAlpha(): void
    {
        $src = $this->fixturesDir . '/transparent.png';

        if (self::webpSupported()) {
            $webp = (new ImageProcessor($this->tmpDir))->process($src);
            $this->assertSame('image/webp', $webp->mime);
            $decoded = imagecreatefromwebp($webp->largeTmp);
            $this->assertTrue($decoded !== false);
            $rgba = imagecolorat($decoded, 0, 0);
            imagedestroy($decoded);
            $alpha = ($rgba >> 24) & 0x7F;
            $this->assertTrue($alpha > 0, 'Expected transparent corner in WebP output');
        }

        $jpeg = (new ImageProcessor($this->tmpDir, 15728640, true))->process($src);
        $this->assertSame('image/jpeg', $jpeg->mime);
        $decoded = imagecreatefromjpeg($jpeg->largeTmp);
        $this->assertTrue($decoded !== false);
        $rgb = imagecolorat($decoded, 0, 0);
        imagedestroy($decoded);
        $r = ($rgb >> 16) & 0xFF;
        $g = ($rgb >> 8) & 0xFF;
        $b = $rgb & 0xFF;
        $this->assertTrue($r > 240 && $g > 240 && $b > 240, 'JPEG fallback corner should be white');
    }

    public function testPixelBombRejected(): void
    {
        $before = memory_get_usage(true);
        $e = $this->assertThrows(
            ValidationException::class,
            fn () => (new ImageProcessor($this->tmpDir))->process($this->fixturesDir . '/tiny-huge-dims.png'),
            'Изображението е твърде голямо. Максимум 30 мегапиксела.'
        );
        $this->assertSame('file', $e->field);
        $used = memory_get_usage(true) - $before;
        $this->assertTrue($used < 32 * 1024 * 1024, 'Pixel bomb should not decode into memory');
    }

    public function testNotAnImage(): void
    {
        $e = $this->assertThrows(
            ValidationException::class,
            fn () => (new ImageProcessor($this->tmpDir))->process($this->fixturesDir . '/not-an-image.jpg'),
            'Изберете JPG, PNG, WebP или AVIF изображение.'
        );
        $this->assertSame('file', $e->field);
    }

    public function testPolyglotIsReencoded(): void
    {
        $result = (new ImageProcessor($this->tmpDir))->process($this->fixturesDir . '/polyglot.jpg');
        $large = (string) file_get_contents($result->largeTmp);
        $thumb = (string) file_get_contents($result->thumbTmp);
        $this->assertStringNotContains('<?php', $large);
        $this->assertStringNotContains('<?php', $thumb);
    }

    public function testExifOrientationApplied(): void
    {
        if (!function_exists('exif_read_data')) {
            return;
        }

        $result = (new ImageProcessor($this->tmpDir))->process($this->fixturesDir . '/rotated-exif6.jpg');
        $this->assertSame(300, $result->width);
        $this->assertSame(400, $result->height);
    }

    public function testTooBig(): void
    {
        $path = $this->tmpDir . '/huge.bin';
        $fh = fopen($path, 'wb');
        $this->assertTrue($fh !== false);
        ftruncate($fh, 16 * 1024 * 1024);
        fclose($fh);
        $this->assertSame(16 * 1024 * 1024, (int) filesize($path));

        $e = $this->assertThrows(
            ValidationException::class,
            fn () => (new ImageProcessor($this->tmpDir))->process($path),
            'Максималният размер на файла е 15 MB.'
        );
        $this->assertSame('file', $e->field);
    }

    private static function webpSupported(): bool
    {
        if (!function_exists('imagewebp')) {
            return false;
        }
        $info = gd_info();
        return !empty($info['WebP Support']);
    }
}
