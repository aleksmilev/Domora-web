<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class ContentRepository
{
    public function __construct(private Database $db)
    {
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
}
