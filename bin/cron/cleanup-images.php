#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\Clock;
use App\Core\CronRunner;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Mailer;
use App\Services\Images\ImageCleanup;
use App\Services\Images\ImageStore;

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

/** @var array<string, mixed> $dbCfg */
$dbCfg = config('db');
if (!is_array($dbCfg) || trim((string) ($dbCfg['name'] ?? '')) === '') {
    fwrite(STDERR, "Config db is not set.\n");
    exit(1);
}

$uploads = config('paths.uploads');
if (!is_string($uploads) || $uploads === '') {
    $uploads = APP_ROOT . '/public/uploads';
}

$cleanup = new ImageCleanup(
    new Database($dbCfg),
    new ImageStore($uploads),
    new Clock(),
    $logger,
);

$runner = new CronRunner($storage, $logger, $mailer, $alertsTo);
exit($runner->run('cleanup-images', static fn (): array => $cleanup->run(false)));
