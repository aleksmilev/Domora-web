<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Kernel;
use App\Core\Logger;
use App\Models\ContentRepository;

final class Content
{
    /** @var array<string, string>|null */
    private ?array $blocks = null;

    /** @var array<string, array{
     *   path: string,
     *   thumbPath: string,
     *   width: int,
     *   height: int,
     *   thumbWidth: int,
     *   thumbHeight: int,
     *   isCutout: bool,
     *   alt: string
     * }>|null
     */
    private ?array $images = null;

    /**
     * @param array{
     *   keys: array<string, array{label: string, type: string, default: string, hint: ?string}>,
     *   images: array<string, array{label: string, defaultSeedImage: string}>,
     *   groups: array<string, array<string, mixed>>
     * } $registry
     */
    public function __construct(
        private ContentRepository $repo,
        private array $registry,
    ) {
    }

    public function get(string $key): string
    {
        $this->preload();
        if (array_key_exists($key, $this->blocks ?? [])) {
            return (string) $this->blocks[$key];
        }
        if (isset($this->registry['keys'][$key])) {
            return (string) $this->registry['keys'][$key]['default'];
        }

        $debug = config('debug') === true;
        if ($debug) {
            throw new \LogicException("Unknown content key: {$key}");
        }

        if (Kernel::hasInstance()) {
            try {
                /** @var Logger $logger */
                $logger = Kernel::instance()->container()->get(Logger::class);
                $logger->warning('Unknown content key', ['key' => $key]);
            } catch (\Throwable) {
                // ignore logging failures
            }
        }
        return '';
    }

    /**
     * @return array{
     *   path: string,
     *   thumbPath: string,
     *   width: int,
     *   height: int,
     *   thumbWidth: int,
     *   thumbHeight: int,
     *   isCutout: bool,
     *   alt: string
     * }|null
     */
    public function image(string $key): ?array
    {
        $this->preload();
        return $this->images[$key] ?? null;
    }

    /** @return array<string, mixed> */
    public function group(string $id): array
    {
        if (!isset($this->registry['groups'][$id])) {
            throw new \LogicException("Unknown content group: {$id}");
        }
        return $this->registry['groups'][$id];
    }

    /** @return array{keys: array<string, mixed>, images: array<string, mixed>, groups: array<string, mixed>} */
    public function registry(): array
    {
        return $this->registry;
    }

    public function flush(): void
    {
        $this->blocks = null;
        $this->images = null;
    }

    private function preload(): void
    {
        if ($this->blocks !== null && $this->images !== null) {
            return;
        }
        $this->blocks = $this->repo->allBlocks();
        $this->images = $this->repo->allImages();
    }
}
