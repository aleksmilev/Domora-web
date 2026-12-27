<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\ErrorHandler;

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $path = APP_ROOT . '/app/' . $relative . '.php';
    if (is_file($path)) {
        require $path;
    }
});

require APP_ROOT . '/app/helpers.php';

$config = Config::load(APP_ROOT);

// Public uploads directory lives under the web root. Hosts with a split layout (code outside
// the web root) can point it at the real public folder with paths.uploads in config.local.php.
$uploadsOverride = $config->get('paths.uploads');
if (!is_string($uploadsOverride) || $uploadsOverride === '') {
    $config->set('paths.uploads', APP_ROOT . '/public/uploads');
}

date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');
ini_set('default_charset', 'UTF-8');

$env = (string) $config->get('env', 'production');
if ($env !== 'test') {
    $appKey = (string) $config->get('security.app_key', '');
    $decoded = $appKey !== '' ? base64_decode($appKey, true) : false;
    if ($decoded === false || strlen($decoded) !== 32) {
        throw new RuntimeException(
            'security.app_key must be 32 random bytes, base64-encoded. Generate with: php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"'
        );
    }
}

ErrorHandler::register();
