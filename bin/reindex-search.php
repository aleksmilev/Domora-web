#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Models\CatalogRepository;

$useTest = in_array('--test', $argv, true);
$cfgKey = $useTest ? 'db_test' : 'db';
/** @var array<string, mixed> $cfg */
$cfg = config($cfgKey);
if (!is_array($cfg) || trim((string) ($cfg['name'] ?? '')) === '') {
    fwrite(STDERR, "Config {$cfgKey} is not set.\n");
    exit(1);
}

$db = new Database($cfg);
$n = (new CatalogRepository($db))->reindexSearchText();
echo "Reindexed {$n} products.\n";
exit(0);
