<?php
declare(strict_types=1);

$appRoot = is_file(__DIR__ . '/.app-path.php') ? require __DIR__ . '/.app-path.php' : dirname(__DIR__);
require $appRoot . '/app/bootstrap.php';

App\Core\Kernel::fromGlobals()->send();
