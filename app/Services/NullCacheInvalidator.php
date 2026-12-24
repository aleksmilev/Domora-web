<?php
declare(strict_types=1);

namespace App\Services;

final class NullCacheInvalidator implements CacheInvalidator
{
    public function purgeAll(): void
    {
    }
}
