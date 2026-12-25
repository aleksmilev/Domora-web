#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Clock;
use App\Core\Database;
use App\Models\CatalogRepository;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;

$fresh = in_array('--fresh', $argv, true);
$useTest = in_array('--test', $argv, true);
$force = in_array('--force', $argv, true);

if (config('env') === 'production' && !$force) {
    fwrite(STDERR, "Refusing to seed production. Pass --force if you really mean it.\n");
    exit(1);
}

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

$db = new Database($cfg);
$clock = new Clock();
$images = new SeedImages(
    $db,
    $clock,
    $uploads,
    APP_ROOT . '/demo/assets/images'
);
$seeder = new DemoSeeder(
    $db,
    $clock,
    $images,
    $uploads,
    APP_ROOT . '/database/seed/demo-catalog.json',
    APP_ROOT . '/database/seed/demo-extras.php'
);

try {
    $counts = $seeder->run($fresh);
    $reindexed = (new CatalogRepository($db))->reindexSearchText();
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

echo sprintf(
    "Seeded: %d categories, %d products, %d variants, %d images\n",
    $counts['categories'],
    $counts['products'],
    $counts['variants'],
    $counts['images']
);
echo "Reindexed {$reindexed} products.\n";
exit(0);
