#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

/**
 * Creates storage and uploads directories for local or deployed installs.
 */

$root = dirname(__DIR__);

$storageDirs = [
    'storage/cache/pages',
    'storage/logs',
    'storage/sessions',
    'storage/backups',
    'storage/tmp',
];

foreach ($storageDirs as $rel) {
    $dir = $root . '/' . $rel;
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        fwrite(STDERR, "Failed to create {$dir}\n");
        exit(1);
    }
    chmod($dir, 0750);
}

$uploads = $root . '/public/uploads';
if (!is_dir($uploads) && !mkdir($uploads, 0755, true) && !is_dir($uploads)) {
    fwrite(STDERR, "Failed to create {$uploads}\n");
    exit(1);
}
chmod($uploads, 0755);

$htaccessSrc = $root . '/config/uploads.htaccess';
$htaccess = $uploads . '/.htaccess';
if (!is_file($htaccessSrc)) {
    fwrite(STDERR, "Missing {$htaccessSrc}\n");
    exit(1);
}
$contents = file_get_contents($htaccessSrc);
if ($contents === false) {
    fwrite(STDERR, "Cannot read {$htaccessSrc}\n");
    exit(1);
}
if (file_put_contents($htaccess, $contents) === false) {
    fwrite(STDERR, "Cannot write {$htaccess}\n");
    exit(1);
}

echo "OK  install-dirs\n";
