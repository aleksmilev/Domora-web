<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Clock;
use App\Core\Database;
use App\Services\Images\ProcessedImage;

final class ImageRepository
{
    public function __construct(
        private Database $db,
        private Clock $clock,
    ) {
    }

    /**
     * @param array{path: string, thumbPath: string} $paths
     */
    public function create(array $paths, ProcessedImage $p, bool $isCutout): int
    {
        return $this->db->insert(
            'INSERT INTO images (
                path, thumb_path, width, height, thumb_width, thumb_height,
                bytes, mime, is_cutout, created_at
             ) VALUES (
                :path, :thumb, :w, :h, :tw, :th, :bytes, :mime, :cutout, :at
             )',
            [
                'path' => $paths['path'],
                'thumb' => $paths['thumbPath'],
                'w' => $p->width,
                'h' => $p->height,
                'tw' => $p->thumbWidth,
                'th' => $p->thumbHeight,
                'bytes' => $p->bytes,
                'mime' => $p->mime,
                'cutout' => $isCutout ? 1 : 0,
                'at' => $this->clock->nowDb(),
            ]
        );
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->one(
            'SELECT * FROM images WHERE id = :id LIMIT 1',
            ['id' => $id]
        );
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, mixed>>
     */
    public function findMany(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        [$in, $params] = $this->db->inList('id', $ids);
        $rows = $this->db->all(
            'SELECT * FROM images WHERE id IN ' . $in,
            $params
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['id']] = $row;
        }
        return $out;
    }

    public function setCutout(int $id, bool $v): void
    {
        $this->db->run(
            'UPDATE images SET is_cutout = :v WHERE id = :id',
            ['v' => $v ? 1 : 0, 'id' => $id]
        );
    }

    /**
     * Unused image rows older than the given UTC datetime (not referenced by
     * categories, product_images, or content_images).
     *
     * @return list<array<string, mixed>>
     */
    public function unusedOlderThan(string $utcDateTime): array
    {
        return $this->db->all(
            'SELECT i.*
             FROM images i
             WHERE i.created_at < :before
               AND NOT EXISTS (
                   SELECT 1 FROM categories c WHERE c.image_id = i.id
               )
               AND NOT EXISTS (
                   SELECT 1 FROM product_images pi WHERE pi.image_id = i.id
               )
               AND NOT EXISTS (
                   SELECT 1 FROM content_images ci WHERE ci.image_id = i.id
               )
             ORDER BY i.id',
            ['before' => $utcDateTime]
        );
    }

    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM images WHERE id = :id', ['id' => $id]);
    }

    /**
     * Public API image shape.
     *
     * @param array<string, mixed> $row
     * @return array{
     *   id: int,
     *   url: string,
     *   thumbUrl: string,
     *   width: int,
     *   height: int,
     *   thumbWidth: int,
     *   thumbHeight: int,
     *   isCutout: bool
     * }
     */
    public function toPublic(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'url' => upload_url((string) $row['path']),
            'thumbUrl' => upload_url((string) $row['thumb_path']),
            'width' => (int) $row['width'],
            'height' => (int) $row['height'],
            'thumbWidth' => (int) $row['thumb_width'],
            'thumbHeight' => (int) $row['thumb_height'],
            'isCutout' => (bool) $row['is_cutout'],
        ];
    }
}
