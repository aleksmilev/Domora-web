#!/usr/bin/env php
<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Clock;
use App\Core\Database;
use App\Core\Migrator;

$useTest = in_array('--test', $argv, true);
$cfgKey = $useTest ? 'db_test' : 'db';

/** @var array<string, mixed> $cfg */
$cfg = config($cfgKey);
if (!is_array($cfg) || trim((string) ($cfg['name'] ?? '')) === '') {
    fwrite(STDERR, "Config {$cfgKey} is not set.\n");
    exit(1);
}

$dir = APP_ROOT . '/database/migrations';
if (!is_dir($dir)) {
    if (!mkdir($dir, 0750, true) && !is_dir($dir)) {
        fwrite(STDERR, "Cannot create migrations directory: {$dir}\n");
        exit(1);
    }
}

$db = new Database($cfg);
$clock = new Clock();
$migrator = new Migrator($db, $dir, $clock);

try {
    $applied = $migrator->migrate();
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}

if ($applied === []) {
    echo "Nothing to migrate.\n";
    exit(0);
}

foreach ($applied as $file) {
    echo "Applied: {$file}\n";
}
exit(0);
