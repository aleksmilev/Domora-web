#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only be run from the command line.\n");
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Clock;
use App\Core\Database;
use App\Models\AdminUserRepository;
use App\Models\AuditLog;

$email = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--email=')) {
        $email = substr($arg, 8);
    }
}

if ($email === null || trim($email) === '') {
    fwrite(STDERR, "Usage: php bin/admin-reset-2fa.php --email=…\n");
    exit(1);
}

$email = strtolower(trim($email));

/** @var array<string, mixed> $cfg */
$cfg = config('db');
$db = new Database($cfg);
$clock = new Clock();
$users = new AdminUserRepository($db, $clock);
$audit = new AuditLog($db, $clock);

$user = $users->findByEmail($email);
if ($user === null) {
    fwrite(STDERR, "No admin found for that email.\n");
    exit(1);
}

$users->setTotp((int) $user['id'], null, null);
$audit->record(
    null,
    'totp',
    'admin',
    (int) $user['id'],
    'CLI: нулиран 2FA за ' . $email,
    null
);

echo "2FA reset for {$email} (admin #{$user['id']}).\n";
exit(0);
