#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

/**
 * Hosting capability check. Does not require app bootstrap.
 * Prints one line per check: OK|WARN|FAIL  <name>  <value>
 */

function line(string $status, string $name, string $value): void
{
    echo $status . '  ' . $name . '  ' . $value . PHP_EOL;
}

function parseBytes(string $value): int
{
    $value = trim($value);
    if ($value === '' || $value === '-1') {
        return PHP_INT_MAX;
    }
    if (!preg_match('/^(\d+)\s*([KMG])?$/i', $value, $m)) {
        return 0;
    }
    $n = (int) $m[1];
    $unit = strtoupper($m[2] ?? '');
    return match ($unit) {
        'K' => $n * 1024,
        'M' => $n * 1024 * 1024,
        'G' => $n * 1024 * 1024 * 1024,
        default => $n,
    };
}

// php_version
$phpVersion = PHP_VERSION;
if (version_compare($phpVersion, '8.3.0', '>=')) {
    $status = version_compare($phpVersion, '8.5.0', '>=') ? 'OK' : 'OK';
    $note = version_compare($phpVersion, '8.5.0', '>=')
        ? $phpVersion
        : $phpVersion . ' (8.5 expected on host)';
    line($status, 'php_version', $note);
} else {
    line('FAIL', 'php_version', $phpVersion . ' (need >= 8.3)');
}

// Required extensions
$required = ['pdo_mysql', 'mbstring', 'gd', 'fileinfo', 'sodium', 'openssl', 'json', 'ctype'];
foreach ($required as $ext) {
    if (extension_loaded($ext)) {
        line('OK', 'ext_' . $ext, 'loaded');
    } else {
        line('FAIL', 'ext_' . $ext, 'missing');
    }
}

// Optional / warn extensions
$optional = ['intl', 'opcache', 'curl'];
foreach ($optional as $ext) {
    if (extension_loaded($ext)) {
        line('OK', 'ext_' . $ext, 'loaded');
    } else {
        line('WARN', 'ext_' . $ext, 'missing');
    }
}

// GD WebP / AVIF
if (extension_loaded('gd') && function_exists('gd_info')) {
    $gd = gd_info();
    $webp = !empty($gd['WebP Support']);
    line($webp ? 'OK' : 'WARN', 'gd_webp', $webp ? 'yes' : 'no (JPEG fallback will be used)');
    $avif = !empty($gd['AVIF Support']);
    line('OK', 'gd_avif', $avif ? 'yes' : 'no (info only)');
} else {
    line('FAIL', 'gd_webp', 'gd not available');
    line('FAIL', 'gd_avif', 'gd not available');
}

// ini values
$uploadMax = ini_get('upload_max_filesize') ?: '';
line(
    parseBytes($uploadMax) >= parseBytes('16M') ? 'OK' : 'FAIL',
    'upload_max_filesize',
    $uploadMax === '' ? '(empty)' : $uploadMax
);

$postMax = ini_get('post_max_size') ?: '';
line(
    parseBytes($postMax) >= parseBytes('20M') ? 'OK' : 'FAIL',
    'post_max_size',
    $postMax === '' ? '(empty)' : $postMax
);

$memory = ini_get('memory_limit') ?: '';
line(
    parseBytes($memory) >= parseBytes('256M') ? 'OK' : 'FAIL',
    'memory_limit',
    $memory === '' ? '(empty)' : $memory
);

line('OK', 'max_execution_time', (string) (ini_get('max_execution_time') ?: '(empty)'));
line('OK', 'session.save_path', (string) (ini_get('session.save_path') ?: '(empty)'));

// Argon2id
$argonOk = false;
$argonNote = 'unavailable';
if (defined('PASSWORD_ARGON2ID')) {
    try {
        $hash = password_hash('domora-check', PASSWORD_ARGON2ID);
        $argonOk = is_string($hash) && $hash !== '' && password_verify('domora-check', $hash);
        $argonNote = $argonOk ? 'works' : 'hash/verify failed';
    } catch (Throwable $e) {
        $argonNote = 'error: ' . $e->getMessage();
    }
}
line($argonOk ? 'OK' : 'WARN', 'password_argon2id', $argonOk ? 'works' : $argonNote . ' (bcrypt fallback)');

// random_bytes
try {
    $bytes = random_bytes(32);
    line(strlen($bytes) === 32 ? 'OK' : 'FAIL', 'random_bytes', 'works');
} catch (Throwable $e) {
    line('FAIL', 'random_bytes', $e->getMessage());
}

// mail
line(function_exists('mail') ? 'OK' : 'FAIL', 'mail', function_exists('mail') ? 'available' : 'missing');

// rsync
$rsync = null;
if (function_exists('shell_exec')) {
    $rsync = @shell_exec('command -v rsync 2>/dev/null');
}
if (is_string($rsync) && trim($rsync) !== '') {
    line('OK', 'rsync', trim($rsync));
} else {
    line('WARN', 'rsync', 'missing');
}

exit(0);
