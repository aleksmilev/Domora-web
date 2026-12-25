<?php
declare(strict_types=1);

namespace App\Core;

final class ErrorHandler
{
    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        $debug = config('debug', false) === true;
        ini_set('display_errors', $debug ? '1' : '0');
        ini_set('display_startup_errors', $debug ? '1' : '0');
        error_reporting(E_ALL);
        // Keep call arguments (customer data) out of exception traces and logs.
        ini_set('zend.exception_ignore_args', '1');

        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            // Deprecations (new PHP releases) must not take the site down:
            // fall through to PHP's own handler, which only logs them.
            if (($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
                return false;
            }
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });

        set_exception_handler(static function (\Throwable $e): void {
            if (PHP_SAPI === 'cli') {
                fwrite(STDERR, $e::class . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
                exit(1);
            }
            // HTTP: Kernel::handle should catch; this is a last resort.
            http_response_code(500);
            echo 'Възникна грешка. Опитайте отново.';
        });

        register_shutdown_function(static function (): void {
            $error = error_get_last();
            if ($error === null) {
                return;
            }
            $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];
            if (!in_array($error['type'], $fatalTypes, true)) {
                return;
            }
            try {
                if (class_exists(Kernel::class, false) && Kernel::hasInstance()) {
                    Kernel::instance()->container()->get(Logger::class)->error('Fatal error', [
                        'message' => $error['message'],
                        'file' => $error['file'],
                        'line' => $error['line'],
                    ]);
                }
            } catch (\Throwable) {
                // Avoid throwing from shutdown.
            }
        });
    }
}
