<?php
declare(strict_types=1);

namespace App\Core;

final class PageCache
{
    private const CACHE_CONTROL = 'public, max-age=0, must-revalidate';

    public function __construct(
        private string $dir,
        private Clock $clock,
        private int $maxFiles,
        private bool $enabled,
    ) {
        $this->dir = rtrim($dir, '/');
    }

    public function key(Request $r): ?string
    {
        if (!$this->enabled) {
            return null;
        }

        $method = $r->method();
        if ($method !== 'GET' && $method !== 'HEAD') {
            return null;
        }

        $path = $r->path();
        if (str_starts_with($path, '/admin') || str_starts_with($path, '/api')) {
            return null;
        }

        if ($r->cookie((string) config('session.name', 'domora_admin')) !== null) {
            return null;
        }

        $canonicalQuery = $this->canonicalQuery($r);
        if (strlen($canonicalQuery) > 500) {
            return null;
        }

        return sha1($path . '?' . $canonicalQuery);
    }

    public function get(Request $r): ?Response
    {
        $k = $this->key($r);
        if ($k === null) {
            return null;
        }

        $metaPath = $this->metaPath($k);
        $bodyPath = $this->bodyPath($k);
        if (!is_file($metaPath) || !is_file($bodyPath)) {
            return null;
        }

        $raw = @file_get_contents($metaPath);
        if ($raw === false) {
            return null;
        }

        try {
            /** @var mixed $meta */
            $meta = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $this->deleteEntry($k);
            return null;
        }

        if (!is_array($meta)) {
            $this->deleteEntry($k);
            return null;
        }

        $expiresAt = (int) ($meta['expiresAt'] ?? 0);
        if ($expiresAt <= $this->clock->now()->getTimestamp()) {
            $this->deleteEntry($k);
            return null;
        }

        $etag = (string) ($meta['etag'] ?? '');
        $inm = $r->header('If-None-Match');
        if ($inm !== null && $etag !== '' && trim($inm) === $etag) {
            return (new Response('', 304, [
                'ETag' => $etag,
                'Cache-Control' => self::CACHE_CONTROL,
                'X-Cache' => 'HIT',
            ]));
        }

        $body = @file_get_contents($bodyPath);
        if ($body === false) {
            $this->deleteEntry($k);
            return null;
        }

        $status = (int) ($meta['status'] ?? 200);
        /** @var array<string, string> $headers */
        $headers = [];
        if (isset($meta['headers']) && is_array($meta['headers'])) {
            foreach ($meta['headers'] as $name => $value) {
                if (is_string($name) && is_string($value)) {
                    $headers[$name] = $value;
                }
            }
        }
        $headers['ETag'] = $etag;
        $headers['Cache-Control'] = self::CACHE_CONTROL;
        $headers['X-Cache'] = 'HIT';

        return new Response($body, $status, $headers);
    }

    public function put(Request $r, Response $res, bool $routeIsCacheable): void
    {
        if (!$routeIsCacheable || !$this->enabled) {
            return;
        }

        if ($res->status() !== 200) {
            return;
        }

        if ($this->hasSetCookie($res)) {
            return;
        }

        $k = $this->key($r);
        if ($k === null) {
            return;
        }

        $hasQuery = $this->canonicalQuery($r) !== '';
        if ($hasQuery && $this->entryCount() >= $this->maxFiles) {
            return;
        }

        $this->ensureDir();

        $etag = '"' . sha1($res->body()) . '"';
        $expiresAt = min(
            $this->clock->now()->getTimestamp() + 86400,
            $this->clock->nextSofiaMidnightUtc()->getTimestamp()
        );

        $headers = [];
        foreach ($res->headers() as $name => $value) {
            if (strcasecmp($name, 'Set-Cookie') === 0) {
                continue;
            }
            if (strcasecmp($name, 'X-Cache') === 0) {
                continue;
            }
            $headers[$name] = $value;
        }
        $headers['ETag'] = $etag;
        $headers['Cache-Control'] = self::CACHE_CONTROL;

        $meta = [
            'status' => 200,
            'headers' => $headers,
            'expiresAt' => $expiresAt,
            'etag' => $etag,
        ];

        $shard = $this->dir . '/' . substr($k, 0, 2);
        if (!is_dir($shard) && !@mkdir($shard, 0750, true) && !is_dir($shard)) {
            return;
        }

        $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $tmpMeta = $shard . '/' . $k . '.json.tmp-' . bin2hex(random_bytes(4));
        $tmpBody = $shard . '/' . $k . '.html.tmp-' . bin2hex(random_bytes(4));

        if (@file_put_contents($tmpMeta, $metaJson) === false) {
            @unlink($tmpMeta);
            return;
        }
        if (@file_put_contents($tmpBody, $res->body()) === false) {
            @unlink($tmpMeta);
            @unlink($tmpBody);
            return;
        }

        if (!@rename($tmpMeta, $this->metaPath($k))) {
            @unlink($tmpMeta);
            @unlink($tmpBody);
            return;
        }
        if (!@rename($tmpBody, $this->bodyPath($k))) {
            @unlink($tmpBody);
            @unlink($this->metaPath($k));
            return;
        }

        $this->incrementCount();
    }

    public function decorateFresh(Response $res): Response
    {
        if ($res->status() !== 200 || $this->hasSetCookie($res)) {
            return $res;
        }
        $etag = '"' . sha1($res->body()) . '"';
        return $res
            ->withHeader('ETag', $etag)
            ->withHeader('Cache-Control', self::CACHE_CONTROL);
    }

    public function purgeAll(): void
    {
        $this->ensureDir();
        $parent = dirname($this->dir);
        $base = basename($this->dir);
        $old = $parent . '/' . $base . '.old-' . time() . '-' . bin2hex(random_bytes(4));

        if (!@rename($this->dir, $old)) {
            $this->deleteTree($this->dir);
        }

        if (!@mkdir($this->dir, 0750, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('Cannot recreate page cache directory.');
        }

        if (is_dir($old)) {
            $this->deleteTree($old);
        }
    }

    private function canonicalQuery(Request $r): string
    {
        $query = $r->queryAll();
        $flat = [];
        foreach ($query as $name => $value) {
            if (!is_string($name)) {
                continue;
            }
            if ($value === null || $value === '') {
                continue;
            }
            // Listing filters read array params (size[]=…), so they must be part
            // of the key or a filtered page would be stored under the clean URL.
            $flat[$name] = is_array($value) ? $value : (string) $value;
        }
        ksort($flat, SORT_STRING);
        if ($flat === []) {
            return '';
        }
        return http_build_query($flat, '', '&', PHP_QUERY_RFC3986);
    }

    private function metaPath(string $k): string
    {
        return $this->dir . '/' . substr($k, 0, 2) . '/' . $k . '.json';
    }

    private function bodyPath(string $k): string
    {
        return $this->dir . '/' . substr($k, 0, 2) . '/' . $k . '.html';
    }

    private function deleteEntry(string $k): void
    {
        @unlink($this->metaPath($k));
        @unlink($this->bodyPath($k));
    }

    private function hasSetCookie(Response $res): bool
    {
        foreach ($res->headers() as $name => $_value) {
            if (strcasecmp($name, 'Set-Cookie') === 0) {
                return true;
            }
        }
        return false;
    }

    private function ensureDir(): void
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0750, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('Cannot create page cache directory: ' . $this->dir);
        }
    }

    private function entryCount(): int
    {
        $countFile = $this->dir . '/.count';
        if (!is_file($countFile)) {
            return 0;
        }
        $fh = @fopen($countFile, 'rb');
        if ($fh === false) {
            return 0;
        }
        try {
            flock($fh, LOCK_SH);
            $raw = stream_get_contents($fh);
            return max(0, (int) trim((string) $raw));
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private function incrementCount(): void
    {
        $this->ensureDir();
        $countFile = $this->dir . '/.count';
        $fh = @fopen($countFile, 'c+b');
        if ($fh === false) {
            return;
        }
        try {
            flock($fh, LOCK_EX);
            $raw = stream_get_contents($fh);
            $n = max(0, (int) trim((string) $raw)) + 1;
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, (string) $n);
            fflush($fh);
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private function deleteTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->deleteTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
