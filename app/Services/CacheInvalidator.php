<?php
declare(strict_types=1);

namespace App\Services;

interface CacheInvalidator
{
    public function purgeAll(): void;
}
