<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Clock;
use App\Core\Database;

final class ContentRepository
{
    public function __construct(
        private Database $db,
        private ?Clock $clock = null,
    ) {
    }

    /**
     * @return array<string, string> key => value
     */
    public function allBlocks(): array
    {
        $rows = $this->db->all('SELECT `key`, value FROM content_blocks');
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['key']] = (string) $row['value'];
        }
        return $out;
    }

    /**
     * @return array<string, array{
     *   path: string,
     *   thumbPath: string,
     *   width: int,
     *   height: int,
     *   thumbWidth: int,
     *   thumbHeight: int,
     *   isCutout: bool,
     *   alt: string
     * }>
     */
    public function allImages(): array
    {
        $rows = $this->db->all(
            'SELECT ci.`key`, ci.alt,
                    i.path, i.thumb_path, i.width, i.height,
                    i.thumb_width, i.thumb_height, i.is_cutout
             FROM content_images ci
             INNER JOIN images i ON i.id = ci.image_id'
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['key']] = [
                'path' => (string) $row['path'],
                'thumbPath' => (string) $row['thumb_path'],
                'width' => (int) $row['width'],
                'height' => (int) $row['height'],
                'thumbWidth' => (int) $row['thumb_width'],
                'thumbHeight' => (int) $row['thumb_height'],
                'isCutout' => ((int) $row['is_cutout']) === 1,
                'alt' => (string) $row['alt'],
            ];
        }
        return $out;
    }

    /**
     * @param list<string> $textKeys
     * @param list<string> $imageKeys
     */
    public function groupVersion(array $textKeys, array $imageKeys): string
    {
        $times = [];
        if ($textKeys !== []) {
            [$in, $params] = $this->db->inList('k', $textKeys);
            $row = $this->db->one(
                'SELECT MAX(updated_at) AS m FROM content_blocks WHERE `key` IN ' . $in,
                $params
            );
            if ($row !== null && $row['m'] !== null) {
                $times[] = (string) $row['m'];
            }
        }
        if ($imageKeys !== []) {
            [$in, $params] = $this->db->inList('k', $imageKeys);
            $row = $this->db->one(
                'SELECT MAX(updated_at) AS m FROM content_images WHERE `key` IN ' . $in,
                $params
            );
            if ($row !== null && $row['m'] !== null) {
                $times[] = (string) $row['m'];
            }
        }
        if ($times === []) {
            return '0';
        }
        return max($times);
    }

    /**
     * @param array<string, string> $values key => value
     */
    public function upsertTexts(array $values, int $adminId): void
    {
        if ($values === []) {
            return;
        }
        $at = $this->clockOrNow();
        foreach ($values as $key => $value) {
            $this->db->run(
                'INSERT INTO content_blocks (`key`, value, updated_at, updated_by)
                 VALUES (:key, :value, :at, :by)
                 ON DUPLICATE KEY UPDATE
                    value = VALUES(value),
                    updated_at = VALUES(updated_at),
                    updated_by = VALUES(updated_by)',
                [
                    'key' => (string) $key,
                    'value' => (string) $value,
                    'at' => $at,
                    'by' => $adminId,
                ]
            );
        }
    }

    /**
     * @param array<string, array{imageId: int, alt: string}> $images
     */
    public function upsertImages(array $images, int $adminId): void
    {
        if ($images === []) {
            return;
        }
        $at = $this->clockOrNow();
        foreach ($images as $key => $image) {
            $this->db->run(
                'INSERT INTO content_images (`key`, image_id, alt, updated_at, updated_by)
                 VALUES (:key, :image_id, :alt, :at, :by)
                 ON DUPLICATE KEY UPDATE
                    image_id = VALUES(image_id),
                    alt = VALUES(alt),
                    updated_at = VALUES(updated_at),
                    updated_by = VALUES(updated_by)',
                [
                    'key' => (string) $key,
                    'image_id' => (int) $image['imageId'],
                    'alt' => (string) $image['alt'],
                    'at' => $at,
                    'by' => $adminId,
                ]
            );
        }
    }

    /**
     * @param list<string> $keys
     * @return array<string, array{imageId: int, alt: string}>
     */
    public function imageBindings(array $keys): array
    {
        if ($keys === []) {
            return [];
        }
        [$in, $params] = $this->db->inList('k', $keys);
        $rows = $this->db->all(
            'SELECT `key`, image_id, alt FROM content_images WHERE `key` IN ' . $in,
            $params
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['key']] = [
                'imageId' => (int) $row['image_id'],
                'alt' => (string) $row['alt'],
            ];
        }
        return $out;
    }

    private function clockOrNow(): string
    {
        if ($this->clock !== null) {
            return $this->clock->nowDb();
        }
        return gmdate('Y-m-d H:i:s');
    }
}
