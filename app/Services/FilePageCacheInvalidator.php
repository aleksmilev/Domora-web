<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\PageCache;

final class FilePageCacheInvalidator implements CacheInvalidator
{
    public function __construct(private PageCache $cache)
    {
    }

    public function purgeAll(): void
    {
        $this->cache->purgeAll();
    }
}
