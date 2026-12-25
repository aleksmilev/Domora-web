#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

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
            'follow_location' => 0,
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

// Storefront pages → 200
$home = smoke_request($base . '/');
smoke_check('home_200', $home['status'] === 200, 'status=' . $home['status']);

foreach ([
    'categories_200' => '/categories',
    'about_200' => '/about',
    'order_200' => '/order',
] as $name => $path) {
    $res = smoke_request($base . $path);
    smoke_check($name, $res['status'] === 200, 'status=' . $res['status']);
}

// Old slug URLs 301 to the public-id URL, which then renders.
foreach ([
    'mattresses' => '/category/mattresses',
    'product' => '/product/pocket',
] as $name => $path) {
    $old = smoke_request($base . $path);
    $loc = (string) ($old['headers']['location'] ?? '');
    $isId = preg_match('~^/(category|product)/\d{9}$~', $loc) === 1;
    smoke_check($name . '_slug_301', $old['status'] === 301 && $isId, 'status=' . $old['status'] . ' location=' . $loc);
    if ($isId) {
        $new = smoke_request($base . $loc);
        smoke_check($name . '_200', $new['status'] === 200, 'status=' . $new['status']);
    }
}

// Public cart quote without Origin must be rejected
$quoteCtx = stream_context_create([
    'http' => [
        'method' => 'POST',
        'ignore_errors' => true,
        'follow_location' => 0,
        'timeout' => 5,
        'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
        'content' => '{"items":[]}',
    ],
]);
$quoteBody = @file_get_contents($base . '/api/cart/quote', false, $quoteCtx);
$quoteStatus = 0;
foreach ($http_response_header ?? [] as $line) {
    if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
        $quoteStatus = (int) $m[1];
        break;
    }
}
smoke_check(
    'quote_no_origin_403',
    $quoteStatus === 403,
    'status=' . $quoteStatus
);
unset($quoteBody);

// Legacy demo URL → 301
$legacy = smoke_request($base . '/product.html?product=pocket');
$legacyLocation = $legacy['headers']['location'] ?? '';
smoke_check(
    'legacy_product_301',
    $legacy['status'] === 301 && preg_match('~^/product/\\d{9}$~', $legacyLocation) === 1,
    'status=' . $legacy['status'] . ' location=' . $legacyLocation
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
$csp = $home['headers']['content-security-policy'] ?? '';
smoke_check('csp_present', $csp !== '' && str_contains($csp, "script-src 'self'"), $csp !== '' ? 'ok' : 'missing');

exit($failed > 0 ? 1 : 0);
