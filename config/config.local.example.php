<?php
declare(strict_types=1);

/**
 * Copy to config.local.php and fill in secrets for this environment.
 * Generate app_key with:
 *   php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
 */
return [
    // local | test | staging | production
    'env' => 'local',

    // Show detailed HTML errors (never enable in production)
    'debug' => true,

    // Public base URL of this deployment (no trailing slash)
    'app_url' => 'http://127.0.0.1:8000',

    // Application database
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'domora',
        'user' => 'domora',
        'pass' => 'change-me',
    ],

    // Separate database for integration tests (must differ from db.name)
    'db_test' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'domora_test',
        'user' => 'domora',
        'pass' => 'change-me',
    ],

    'security' => [
        // 32 random bytes, base64-encoded (required when env !== test)
        'app_key' => '',
    ],

    'mail' => [
        'from' => 'noreply@domora.example',
        'from_name' => 'Домора',
        'orders_to' => 'orders@domora.example',
        'alerts_to' => 'info@domora.example',
        // Set false locally if sendmail is unavailable
        'enabled' => false,
        // file writes .eml under storage/mail (recommended locally)
        'transport' => 'file',
    ],
];
