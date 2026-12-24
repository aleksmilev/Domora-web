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

$email = null;
$active = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--email=')) {
        $email = substr($arg, 8);
    }
    if (str_starts_with($arg, '--active=')) {
        $active = substr($arg, 9);
    }
}

if ($email === null || trim($email) === '' || ($active !== '0' && $active !== '1')) {
    fwrite(STDERR, "Usage: php bin/admin-set-active.php --email=… --active=0|1\n");
    exit(1);
}

$email = strtolower(trim($email));

/** @var array<string, mixed> $cfg */
$cfg = config('db');
$db = new Database($cfg);
$users = new AdminUserRepository($db, new Clock());

$user = $users->findByEmail($email);
if ($user === null) {
    fwrite(STDERR, "No admin found for that email.\n");
    exit(1);
}

$users->setActive((int) $user['id'], $active === '1');
$state = $active === '1' ? 'active' : 'inactive';
echo "Admin {$email} is now {$state}.\n";
exit(0);
