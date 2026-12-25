#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

/**
 * Pre-launch check: fails while placeholder data is still live.
 * Usage: php bin/check-release.php
 * Exit code 0 = ready, 1 = something still needs attention.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Models\ContentRepository;

$problems = [];
$warnings = [];

// --- Configuration ---------------------------------------------------------
if (config('env') !== 'production') {
    $problems[] = "config env is '" . (string) config('env') . "', expected 'production'.";
}
if (config('debug') === true) {
    $problems[] = 'config debug is on.';
}
$appUrl = (string) config('app_url', '');
if (!str_starts_with($appUrl, 'https://') || str_contains($appUrl, '.example')) {
    $problems[] = "app_url is '{$appUrl}' (needs the real https:// address).";
}
foreach (['from', 'orders_to', 'alerts_to'] as $k) {
    $v = (string) config('mail.' . $k, '');
    if ($v === '' || str_ends_with($v, '.example')) {
        $problems[] = "mail.{$k} is '{$v}' (needs a real address).";
    }
}
if (config('mail.enabled') !== true || config('mail.transport') !== 'mail') {
    $problems[] = "mail must have enabled=true and transport='mail' to send order emails.";
}
if (config('security.hsts') !== true) {
    $warnings[] = 'security.hsts is off (turn it on once HTTPS works).';
}

// --- Database content ------------------------------------------------------
$cfg = config('db');
if (!is_array($cfg) || trim((string) ($cfg['name'] ?? '')) === '') {
    fwrite(STDERR, "Config db is not set.\n");
    exit(1);
}
$db = new Database($cfg);
$stored = (new ContentRepository($db))->allBlocks();
/** @var array{keys: array<string, array{default: string}>} $registry */
$registry = require APP_ROOT . '/app/Content/registry.php';

foreach (['shared.phone', 'shared.company', 'shared.address', 'shared.email', 'shared.shop', 'shared.hours'] as $key) {
    $value = $stored[$key] ?? $registry['keys'][$key]['default'];
    if (!array_key_exists($key, $stored) || $value === $registry['keys'][$key]['default']) {
        $problems[] = "Content '{$key}' still has the placeholder value: {$value}";
    }
}

$promoDate = $stored['home.promo.date'] ?? $registry['keys']['home.promo.date']['default'];
if ($promoDate < (new DateTimeImmutable('now', new DateTimeZone('Europe/Sofia')))->format('Y-m-d')) {
    $warnings[] = "Home promotion end date {$promoDate} is in the past.";
}

$zero = (int) $db->all(
    'SELECT COUNT(*) AS n FROM product_variants v JOIN products p ON p.id = v.product_id
     WHERE v.regular_price_cents = 0 AND p.archived_at IS NULL'
)[0]['n'];
if ($zero > 0) {
    $problems[] = "{$zero} variants of active products have price 0.";
}

foreach ($problems as $p) {
    echo "PROBLEM  {$p}\n";
}
foreach ($warnings as $w) {
    echo "WARNING  {$w}\n";
}
if ($problems === [] && $warnings === []) {
    echo "OK - nothing left to fix.\n";
}
exit($problems === [] ? 0 : 1);
