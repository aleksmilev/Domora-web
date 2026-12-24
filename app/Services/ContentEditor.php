<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ConflictException;
use App\Core\Database;
use App\Core\NotFoundException;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\AuditLog;
use App\Models\ContentRepository;
use App\Models\ImageRepository;

final class ContentEditor
{
    public function __construct(
        private Content $content,
        private ContentRepository $repo,
        private ImageRepository $images,
        private AuditLog $audit,
        private Database $db,
        private CacheInvalidator $cache,
    ) {
    }

    /**
     * @return array{
     *   id: string,
     *   title: string,
     *   wide: bool,
     *   version: string,
     *   sections: list<array{title: ?string, fields: list<array<string, mixed>>}>,
     *   images: list<array<string, mixed>>
     * }
     */
    public function getGroup(string $id): array
    {
        $group = $this->requireGroup($id);
        [$fieldKeys, $sections] = $this->buildSections($group);
        $imageKeys = array_values(array_map('strval', $group['images'] ?? []));
        $bindings = $this->repo->imageBindings($imageKeys);
        $imageRows = [];
        foreach ($bindings as $binding) {
            $imageRows[$binding['imageId']] = true;
        }
        $foundImages = $this->images->findMany(array_map('intval', array_keys($imageRows)));

        $imagesOut = [];
        foreach ($imageKeys as $key) {
            $meta = $this->content->registry()['images'][$key] ?? ['label' => $key];
            $binding = $bindings[$key] ?? null;
            $public = null;
            $alt = '';
            if ($binding !== null) {
                $alt = $binding['alt'];
                $row = $foundImages[$binding['imageId']] ?? null;
                if ($row !== null) {
                    $public = $this->images->toPublic($row);
                }
            }
            $imagesOut[] = [
                'key' => $key,
                'label' => (string) ($meta['label'] ?? $key),
                'image' => $public,
                'alt' => $alt,
            ];
        }

        return [
            'id' => $id,
            'title' => $this->resolveTitle($group, $fieldKeys),
            'wide' => (bool) ($group['wide'] ?? false),
            'version' => $this->repo->groupVersion($fieldKeys, $imageKeys),
            'sections' => $sections,
            'images' => $imagesOut,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{version: string}
     */
    public function saveGroup(string $id, array $payload, int $adminId, ?string $ip): array
    {
        $group = $this->requireGroup($id);
        [$fieldKeys] = $this->buildSections($group);
        $imageKeys = array_values(array_map('strval', $group['images'] ?? []));
        $fieldKeySet = array_fill_keys($fieldKeys, true);
        $imageKeySet = array_fill_keys($imageKeys, true);

        $rawValues = $payload['values'] ?? [];
        if (!is_array($rawValues)) {
            throw new ValidationException('Невалидни данни.');
        }
        $rawImages = $payload['images'] ?? [];
        if ($rawImages instanceof \stdClass) {
            $rawImages = [];
        }
        if (!is_array($rawImages)) {
            throw new ValidationException('Невалидни данни.');
        }

        foreach (array_keys($rawValues) as $key) {
            if (!isset($fieldKeySet[(string) $key])) {
                throw new ValidationException('Невалидни данни.');
            }
        }
        foreach (array_keys($rawImages) as $key) {
            if (!isset($imageKeySet[(string) $key])) {
                throw new ValidationException('Невалидни данни.');
            }
        }

        $currentVersion = $this->repo->groupVersion($fieldKeys, $imageKeys);
        $givenVersion = isset($payload['version']) ? (string) $payload['version'] : '';
        if ($givenVersion !== $currentVersion) {
            throw new ConflictException(
                'Записът е променен от друг потребител. Презаредете и опитайте отново.'
            );
        }

        $registryKeys = $this->content->registry()['keys'];
        $validated = [];
        foreach ($fieldKeys as $key) {
            if (!array_key_exists($key, $rawValues)) {
                throw new ValidationException('Невалидни данни.', $key);
            }
            $meta = $registryKeys[$key] ?? null;
            if ($meta === null) {
                throw new ValidationException('Невалидни данни.', $key);
            }
            $label = (string) $meta['label'];
            $type = (string) $meta['type'];
            $max = $type === 'long'
                ? Validator::LIMITS['content_long_text']
                : Validator::LIMITS['content_text'];
            $value = $rawValues[$key];
            $validated[$key] = match ($type) {
                'email' => Validator::email($value, $label, $key, $max),
                'tel' => Validator::phone($value, $key),
                'date' => (string) Validator::date($value, $key, true),
                default => Validator::text($value, $label, $max, $key, true),
            };
        }

        $validatedImages = [];
        foreach ($rawImages as $key => $imagePayload) {
            $key = (string) $key;
            if (!is_array($imagePayload)) {
                throw new ValidationException('Невалидни данни.', $key);
            }
            $imageId = $imagePayload['imageId'] ?? null;
            if (!is_int($imageId) && !(is_string($imageId) && ctype_digit($imageId))) {
                throw new ValidationException('Невалидни данни.', $key);
            }
            $imageId = (int) $imageId;
            if ($this->images->find($imageId) === null) {
                throw new ValidationException('Невалидни данни.', $key);
            }
            $alt = Validator::text(
                $imagePayload['alt'] ?? '',
                'Алтернативен текст',
                Validator::LIMITS['alt_text'],
                $key,
                false
            );
            $validatedImages[$key] = ['imageId' => $imageId, 'alt' => $alt];
        }

        $changedTexts = [];
        foreach ($validated as $key => $value) {
            if ($value !== $this->content->get($key)) {
                $changedTexts[$key] = $value;
            }
        }

        $title = $this->resolveTitle($group, $fieldKeys);

        $this->db->transaction(function () use (
            $changedTexts,
            $validatedImages,
            $adminId,
            $title,
            $ip
        ): void {
            $this->repo->upsertTexts($changedTexts, $adminId);
            $this->repo->upsertImages($validatedImages, $adminId);
            $this->audit->record(
                $adminId,
                'content_update',
                'content',
                null,
                'Съдържание: ' . $title,
                $ip
            );
        });

        $this->content->flush();
        $this->cache->purgeAll();

        return [
            'version' => $this->repo->groupVersion($fieldKeys, $imageKeys),
        ];
    }

    /** @return array<string, mixed> */
    private function requireGroup(string $id): array
    {
        $groups = $this->content->registry()['groups'];
        if (!isset($groups[$id])) {
            throw new NotFoundException();
        }
        return $groups[$id];
    }

    /**
     * @param array<string, mixed> $group
     * @return array{0: list<string>, 1: list<array{title: ?string, fields: list<array<string, mixed>>}>}
     */
    private function buildSections(array $group): array
    {
        $registryKeys = $this->content->registry()['keys'];
        /** @var array<string, list<array<string, mixed>>> $buckets */
        $buckets = [];
        $order = [];
        $fieldKeys = [];

        foreach ($group['fields'] ?? [] as $entry) {
            $sectionTitle = null;
            $key = null;
            if (is_string($entry)) {
                $key = $entry;
            } elseif (is_array($entry) && isset($entry['key']) && is_string($entry['key'])) {
                $key = $entry['key'];
                if (isset($entry['section']) && is_string($entry['section'])) {
                    $sectionTitle = $entry['section'];
                }
            }
            if ($key === null || !isset($registryKeys[$key])) {
                continue;
            }
            $meta = $registryKeys[$key];
            $type = (string) $meta['type'];
            $max = $type === 'long'
                ? Validator::LIMITS['content_long_text']
                : Validator::LIMITS['content_text'];
            $bucketKey = $sectionTitle ?? '';
            if (!isset($buckets[$bucketKey])) {
                $buckets[$bucketKey] = [];
                $order[] = $bucketKey;
            }
            $buckets[$bucketKey][] = [
                'key' => $key,
                'label' => (string) $meta['label'],
                'type' => $type,
                'value' => $this->content->get($key),
                'hint' => $meta['hint'] ?? null,
                'max' => $max,
            ];
            $fieldKeys[] = $key;
        }

        $sections = [];
        foreach ($order as $bucketKey) {
            $sections[] = [
                'title' => $bucketKey === '' ? null : $bucketKey,
                'fields' => $buckets[$bucketKey],
            ];
        }

        return [$fieldKeys, $sections];
    }

    /**
     * @param array<string, mixed> $group
     * @param list<string> $fieldKeys
     */
    private function resolveTitle(array $group, array $fieldKeys): string
    {
        $title = (string) ($group['title'] ?? '');
        if (!str_contains($title, '{first}')) {
            return $title;
        }
        $first = $fieldKeys[0] ?? null;
        $value = $first !== null ? $this->content->get($first) : '';
        return str_replace('{first}', $value, $title);
    }
}
