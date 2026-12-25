#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__);
$src = $root . '/demo/assets/catalog.js';
$destDir = $root . '/database/seed';
$dest = $destDir . '/demo-catalog.json';

$js = file_get_contents($src);
if ($js === false) {
    fwrite(STDERR, "Cannot read {$src}\n");
    exit(1);
}

$start = strpos($js, '{');
$end = strrpos($js, '}');
if ($start === false || $end === false || $end < $start) {
    fwrite(STDERR, "No JSON object found in catalog.js\n");
    exit(1);
}

$json = substr($js, $start, $end - $start + 1);
$data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

if (!is_dir($destDir) && !mkdir($destDir, 0755, true) && !is_dir($destDir)) {
    fwrite(STDERR, "Cannot create {$destDir}\n");
    exit(1);
}

$out = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
if (file_put_contents($dest, $out . "\n") === false) {
    fwrite(STDERR, "Cannot write {$dest}\n");
    exit(1);
}

$cats = count($data['categories'] ?? []);
$products = count($data['products'] ?? []);
echo "Wrote {$dest} ({$cats} categories, {$products} products)\n";
exit(0);
