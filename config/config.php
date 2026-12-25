<?php
declare(strict_types=1);

/**
 * Default application config. Overridden per environment by config.local.php
 * (merged with array_replace_recursive).
 */
return [
    'env' => 'production',            // local | test | staging | production
    'debug' => false,
    'app_url' => 'https://domora.example',
    'timezone_business' => 'Europe/Sofia',
    'db' => ['host' => 'localhost', 'port' => 3306, 'name' => '', 'user' => '', 'pass' => ''],
    'db_test' => ['host' => 'localhost', 'port' => 3306, 'name' => '', 'user' => '', 'pass' => ''],
    'paths' => ['storage' => APP_ROOT . '/storage', 'uploads' => null /* set in bootstrap to public dir + /uploads */],
    'session' => ['name' => 'domora_admin', 'idle_seconds' => 7200, 'absolute_seconds' => 43200],
    'security' => ['app_key' => '', 'totp_required' => false, 'hsts' => false, 'trusted_origin' => null],
    'mail' => [
        'from' => 'noreply@domora.example',
        'from_name' => 'Домора',
        'orders_to' => 'orders@domora.example',
        'alerts_to' => 'info@domora.example',
        'enabled' => true,
        'transport' => 'mail', // mail | file
    ],
    'cache' => ['enabled' => true, 'max_files' => 2000],
    'catalog' => ['page_size' => 24],
    'admin' => ['products_page_size' => 20],
    'orders' => ['page_size' => 20, 'rate_per_10min' => 5, 'rate_per_day' => 20, 'retention_years' => 5],
    'uploads' => ['max_bytes' => 15728640],
];
