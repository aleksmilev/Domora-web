#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\Clock;
use App\Core\CronRunner;
use App\Core\Logger;
use App\Core\Mailer;
use App\Core\PageCache;
use App\Services\Ops\CacheMidnightPurge;

$storage = rtrim((string) config('paths.storage'), '/');
$logger = new Logger($storage . '/logs');

/** @var array<string, mixed> $mail */
$mail = config('mail');
if (!is_array($mail)) {
    $mail = [];
}
$mailer = new Mailer($mail, $storage, $logger);
$alertsTo = (string) ($mail['alerts_to'] ?? '');
if ($alertsTo === '') {
    fwrite(STDERR, "mail.alerts_to is not set.\n");
    exit(1);
}

$clock = new Clock();
$pageCache = new PageCache(
    $storage . '/cache/pages',
    $clock,
    (int) config('cache.max_files', 2000),
    (bool) config('cache.enabled', true),
);
$purge = new CacheMidnightPurge(
    $pageCache,
    $clock,
    $storage . '/cache/last-purge-date',
);

$runner = new CronRunner($storage, $logger, $mailer, $alertsTo);
exit($runner->run('cache-midnight', static fn (): array => $purge->run()));
