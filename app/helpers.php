<?php
declare(strict_types=1);

/**
 * Global helpers. More functions are added in later tasks.
 */

function config(string $key, mixed $default = null): mixed
{
    return \App\Core\Config::instance()->get($key, $default);
}
