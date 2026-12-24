<?php
declare(strict_types=1);

/**
 * Router script for PHP's built-in server:
 *   php -S 127.0.0.1:8000 -t public public/router.php
 *
 * Serve real static files under public/; otherwise front-controller.
 */
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (!is_string($uri) || $uri === '') {
    $uri = '/';
}

$path = __DIR__ . $uri;
if ($uri !== '/' && is_file($path) && !str_ends_with(strtolower($path), '.php')) {
    return false;
}

require __DIR__ . '/index.php';
