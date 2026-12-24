#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Generates image fixtures for ImageProcessorTest.
 * Run: php tests/fixtures/images/make.php
 */

$dir = __DIR__;

if (!extension_loaded('gd')) {
    fwrite(STDERR, "GD extension required.\n");
    exit(1);
}

function writePngChunk(string $type, string $data): string
{
    return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
}

// landscape.jpg — 3000×2000 solid blue JPEG
$im = imagecreatetruecolor(3000, 2000);
$blue = imagecolorallocate($im, 30, 90, 180);
imagefill($im, 0, 0, $blue);
imagejpeg($im, $dir . '/landscape.jpg', 90);
imagedestroy($im);

// transparent.png — 64×64 with transparent top-left corner
$im = imagecreatetruecolor(64, 64);
imagealphablending($im, false);
imagesavealpha($im, true);
$transparent = imagecolorallocatealpha($im, 0, 0, 0, 127);
imagefilledrectangle($im, 0, 0, 63, 63, $transparent);
$red = imagecolorallocatealpha($im, 220, 40, 40, 0);
imagefilledellipse($im, 40, 40, 40, 40, $red);
imagepng($im, $dir . '/transparent.png');
imagedestroy($im);

// rotated-exif6.jpg — 400×300 pixel data + EXIF Orientation=6
$im = imagecreatetruecolor(400, 300);
$green = imagecolorallocate($im, 40, 160, 70);
$mark = imagecolorallocate($im, 255, 255, 0);
imagefill($im, 0, 0, $green);
imagefilledrectangle($im, 0, 0, 40, 40, $mark); // top-left marker
ob_start();
imagejpeg($im, null, 90);
$jpegBody = ob_get_clean();
imagedestroy($im);
if ($jpegBody === false || !str_starts_with($jpegBody, "\xFF\xD8")) {
    fwrite(STDERR, "Failed to build JPEG body for EXIF fixture.\n");
    exit(1);
}
// Strip SOI, prepend SOI + APP1 EXIF (Orientation = 6), rest of JPEG
$jpegWithoutSoi = substr($jpegBody, 2);
$exifApp1 = buildExifOrientationApp1(6);
file_put_contents($dir . '/rotated-exif6.jpg', "\xFF\xD8" . $exifApp1 . $jpegWithoutSoi);

// tiny-huge-dims.png — IHDR claims 20000×20000, tiny payload
$ihdr = pack('NNCCCCC', 20000, 20000, 8, 2, 0, 0, 0); // 8-bit RGB
$idat = gzcompress(str_repeat("\0", 3), 9); // minimal (invalid stream ok for getimagesize)
if ($idat === false) {
    fwrite(STDERR, "gzcompress failed.\n");
    exit(1);
}
$png = "\x89PNG\r\n\x1a\n"
    . writePngChunk('IHDR', $ihdr)
    . writePngChunk('IDAT', $idat)
    . writePngChunk('IEND', '');
file_put_contents($dir . '/tiny-huge-dims.png', $png);

// not-an-image.jpg — plain text with a .jpg name
file_put_contents($dir . '/not-an-image.jpg', "this is not an image\n");

// polyglot.jpg — valid JPEG with PHP payload appended
$im = imagecreatetruecolor(32, 32);
$gray = imagecolorallocate($im, 120, 120, 120);
imagefill($im, 0, 0, $gray);
ob_start();
imagejpeg($im, null, 85);
$poly = ob_get_clean();
imagedestroy($im);
if ($poly === false) {
    fwrite(STDERR, "Failed to build polyglot JPEG.\n");
    exit(1);
}
file_put_contents($dir . '/polyglot.jpg', $poly . "<?php echo 1; ?>");

echo "OK  wrote fixtures in {$dir}\n";

/**
 * Minimal APP1 Exif segment with IFD0 Orientation tag.
 */
function buildExifOrientationApp1(int $orientation): string
{
    // TIFF (little-endian) with one IFD entry: Orientation (0x0112), SHORT, value=$orientation
    $tiff = 'II'                          // little-endian
        . pack('v', 42)                   // magic
        . pack('V', 8)                    // offset to first IFD
        . pack('v', 1)                    // 1 entry
        . pack('v', 0x0112)               // tag Orientation
        . pack('v', 3)                    // type SHORT
        . pack('V', 1)                    // count
        . pack('v', $orientation) . "\x00\x00" // value in 4-byte field
        . pack('V', 0);                   // next IFD = 0

    $payload = "Exif\0\0" . $tiff;
    $len = strlen($payload) + 2; // includes length bytes themselves
    return "\xFF\xE1" . pack('n', $len) . $payload;
}
