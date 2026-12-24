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
use App\Core\Passwords;
use App\Core\ValidationException;
use App\Models\AdminUserRepository;

$email = null;
$name = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--email=')) {
        $email = substr($arg, 8);
    }
    if (str_starts_with($arg, '--name=')) {
        $name = substr($arg, 7);
    }
}

if ($email === null || $email === '' || $name === null || $name === '') {
    fwrite(STDERR, "Usage: php bin/create-admin.php --email=x@y.z --name=\"Име\"\n");
    exit(1);
}

$email = strtolower(trim($email));
if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "Invalid email.\n");
    exit(1);
}

$password = readPassword('Password: ');
$confirm = readPassword('Confirm password: ');
if ($password !== $confirm) {
    fwrite(STDERR, "Passwords do not match.\n");
    exit(1);
}

try {
    Passwords::validateNew($password, $email);
} catch (ValidationException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

/** @var array<string, mixed> $cfg */
$cfg = config('db');
$db = new Database($cfg);
$clock = new Clock();
$users = new AdminUserRepository($db, $clock);

if ($users->findByEmail($email) !== null) {
    fwrite(STDERR, "An admin with that email already exists.\n");
    exit(1);
}

$id = $users->create($email, $name, Passwords::hash($password));
echo "Created admin #{$id}. TOTP will be set up at first login.\n";
exit(0);

function readPassword(string $prompt): string
{
    fwrite(STDERR, $prompt);
    $stty = false;
    if (function_exists('shell_exec')) {
        $hidden = @shell_exec('stty -echo 2>/dev/null && echo ok');
        $stty = is_string($hidden) && str_contains($hidden, 'ok');
    }
    if (!$stty) {
        fwrite(STDERR, "(warning: password will be visible)\n");
    }
    $line = fgets(STDIN);
    if ($stty) {
        @shell_exec('stty echo 2>/dev/null');
        fwrite(STDERR, "\n");
    }
    if ($line === false) {
        return '';
    }
    return rtrim($line, "\r\n");
}
