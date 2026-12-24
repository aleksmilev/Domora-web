#!/usr/bin/env php
<?php
declare(strict_types=1);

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

$htaccess = $uploads . '/.htaccess';
if (!is_file($htaccess)) {
    // Placeholder; stage 07 replaces with the full deny rules.
    file_put_contents(
        $htaccess,
        "# Placeholder until stage 07\nRequire all denied\n"
    );
}

echo "OK  install-dirs\n";
