#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Real HTTP smoke checks against a running server.
 * Usage: php bin/smoke.php http://127.0.0.1:8000
 */

if ($argc < 2) {
    fwrite(STDERR, "Usage: php bin/smoke.php <baseUrl>\n");
    exit(1);
}

$base = rtrim($argv[1], '/');
$failed = 0;

/**
 * @return array{status: int, headers: array<string, string>, body: string}
 */
function smoke_request(string $url): array
{
    $headers = '';
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'ignore_errors' => true,
            'timeout' => 5,
            'header' => "Accept: */*\r\n",
        ],
    ]);
    $body = @file_get_contents($url, false, $context);
    if ($body === false) {
        $body = '';
    }
    $status = 0;
    $parsed = [];
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
            $status = (int) $m[1];
            continue;
        }
        $pos = strpos($line, ':');
        if ($pos === false) {
            continue;
        }
        $name = strtolower(trim(substr($line, 0, $pos)));
        $value = trim(substr($line, $pos + 1));
        $parsed[$name] = $value;
    }
    return ['status' => $status, 'headers' => $parsed, 'body' => $body];
}

function smoke_check(string $name, bool $ok, string $detail = ''): void
{
    global $failed;
    if ($ok) {
        echo 'PASS  ' . $name . ($detail !== '' ? '  ' . $detail : '') . PHP_EOL;
    } else {
        echo 'FAIL  ' . $name . ($detail !== '' ? '  ' . $detail : '') . PHP_EOL;
        $failed++;
    }
}

// / or /_health → 200
$home = smoke_request($base . '/');
$health = smoke_request($base . '/_health');
$homeOk = $home['status'] === 200 || $health['status'] === 200;
smoke_check(
    'home_or_health_200',
    $homeOk,
    $homeOk
        ? ('status=' . ($home['status'] === 200 ? $home['status'] . ' (/)' : $health['status'] . ' (/_health)'))
        : ('/=' . $home['status'] . ' /_health=' . $health['status'])
);

// /nope → 404
$nope = smoke_request($base . '/nope');
smoke_check('nope_404', $nope['status'] === 404, 'status=' . $nope['status']);

// Sensitive paths must not return 200
foreach (['/config/config.php', '/.git/config', '/../app/bootstrap.php'] as $path) {
    $res = smoke_request($base . $path);
    smoke_check(
        'deny_' . str_replace(['/', '.'], ['_', '_'], $path),
        $res['status'] !== 200,
        'status=' . $res['status']
    );
}

// CSP present on a successful page
$probe = $health['status'] === 200 ? $health : $home;
$csp = $probe['headers']['content-security-policy'] ?? '';
smoke_check('csp_present', $csp !== '' && str_contains($csp, "script-src 'self'"), $csp !== '' ? 'ok' : 'missing');

exit($failed > 0 ? 1 : 0);
