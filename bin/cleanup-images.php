#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Clock;
use App\Core\Database;
use App\Core\Logger;
use App\Services\Images\ImageCleanup;
use App\Services\Images\ImageStore;

$dryRun = in_array('--dry-run', $argv, true);
$verbose = in_array('--verbose', $argv, true);
$useTest = in_array('--test', $argv, true);

$cfgKey = $useTest ? 'db_test' : 'db';
/** @var array<string, mixed> $cfg */
$cfg = config($cfgKey);
if (!is_array($cfg) || trim((string) ($cfg['name'] ?? '')) === '') {
    fwrite(STDERR, "Config {$cfgKey} is not set.\n");
    exit(1);
}

$uploads = config('paths.uploads');
if (!is_string($uploads) || $uploads === '') {
    $uploads = APP_ROOT . '/public/uploads';
}

$storage = rtrim((string) config('paths.storage'), '/');
$logger = new Logger($storage . '/logs');
$cleanup = new ImageCleanup(
    new Database($cfg),
    new ImageStore($uploads),
    new Clock(),
    $logger,
);

try {
    $result = $cleanup->run($dryRun);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

if ($verbose) {
    echo 'rows: ' . $result['rows'] . ', files: ' . $result['files'] . "\n";
}

exit(0);
