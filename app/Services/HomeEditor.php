<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ConflictException;
use App\Core\Database;
use App\Core\ValidationException;
use App\Models\AuditLog;
use App\Models\SettingsRepository;

final class HomeEditor
{
    public const SECTION_IDS = [
        'hero', 'services', 'categories', 'offers', 'guides', 'popular', 'stores',
    ];

    private const SETTING_KEYS = [
        'home.sections',
        'home.hidden',
        'home.featured',
        'home.popular',
    ];

    public function __construct(
        private Database $db,
        private SettingsRepository $settings,
        private AuditLog $audit,
        private CacheInvalidator $cache,
    ) {
    }

    /**
     * @return array{
     *   sections: list<string>,
     *   hidden: list<string>,
     *   featured: list<array<string, mixed>>,
     *   popular: list<array<string, mixed>>,
     *   available: list<array{id: int, name: string}>,
     *   updatedAt: ?string
     * }
     */
    public function load(): array
    {
        /** @var list<string> $sections */
        $sections = $this->stringList($this->settings->get('home.sections', self::SECTION_IDS));
        if ($sections === []) {
            $sections = self::SECTION_IDS;
        }
        /** @var list<string> $hidden */
        $hidden = $this->stringList($this->settings->get('home.hidden', []));
        $featuredIds = $this->intList($this->settings->get('home.featured', []));
        $popularIds = $this->intList($this->settings->get('home.popular', []));

        return [
            'sections' => $sections,
            'hidden' => $hidden,
            'featured' => $this->productCards($featuredIds),
            'popular' => $this->productCards($popularIds),
            'available' => $this->availableProducts(),
            'updatedAt' => $this->settings->maxUpdatedAt(self::SETTING_KEYS),
        ];
    }

    /**
     * @param array<string, mixed> $json
     * @return array{updatedAt: string}
     */
    public function save(array $json, int $adminId): array
    {
        $incoming = (string) ($json['updatedAt'] ?? '');
        $current = $this->settings->maxUpdatedAt(self::SETTING_KEYS);
        if ($current !== null && $incoming !== $current) {
            throw new ConflictException(
                'Записът е променен от друг потребител. Презаредете и опитайте отново.'
            );
        }

        $sections = $this->parseSections($json['sections'] ?? null);
        $hidden = $this->parseHidden($json['hidden'] ?? null, $sections);
        $featured = $this->parseProductIds($json['featured'] ?? null, 'featured');
        $popular = $this->parseProductIds($json['popular'] ?? null, 'popular');

        $this->db->transaction(function () use (
            $sections,
            $hidden,
            $featured,
            $popular,
            $adminId
        ): void {
            $this->settings->set('home.sections', $sections);
            $this->settings->set('home.hidden', $hidden);
            $this->settings->set('home.featured', $featured);
            $this->settings->set('home.popular', $popular);
            $this->audit->record(
                $adminId,
                'home_update',
                'settings',
                null,
                'Настройки на началната страница',
                null
            );
        });

        $this->cache->purgeAll();

        $updatedAt = $this->settings->maxUpdatedAt(self::SETTING_KEYS);
        return ['updatedAt' => $updatedAt ?? ''];
    }

    /**
     * @param list<int> $ids
     * @return list<array<string, mixed>>
     */
    private function productCards(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $card = $this->productCard($id);
            if ($card !== null) {
                $out[] = $card;
            }
        }
        return $out;
    }

    /** @return array<string, mixed>|null */
    private function productCard(int $id): ?array
    {
        $row = $this->db->one(
            'SELECT p.id, p.name, p.code, p.archived_at,
                    i.path, i.thumb_path, i.width, i.height, i.thumb_width, i.thumb_height,
                    i.is_cutout, i.id AS image_row_id
             FROM products p
             LEFT JOIN product_images pi ON pi.product_id = p.id AND pi.role = \'main\'
             LEFT JOIN images i ON i.id = pi.image_id
             WHERE p.id = :id
             LIMIT 1',
            ['id' => $id]
        );
        if ($row === null) {
            return null;
        }
        $image = null;
        if (($row['path'] ?? null) !== null && $row['path'] !== '') {
            $image = [
                'id' => (int) ($row['image_row_id'] ?? 0),
                'url' => upload_url((string) $row['path']),
                'thumbUrl' => upload_url((string) $row['thumb_path']),
                'width' => (int) $row['width'],
                'height' => (int) $row['height'],
                'thumbWidth' => (int) $row['thumb_width'],
                'thumbHeight' => (int) $row['thumb_height'],
                'isCutout' => (bool) $row['is_cutout'],
            ];
        }
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'code' => (string) $row['code'],
            'image' => $image,
            'archived' => $row['archived_at'] !== null,
        ];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function availableProducts(): array
    {
        $rows = $this->db->all(
            'SELECT id, name FROM products
             WHERE archived_at IS NULL
             ORDER BY sort_order ASC, id ASC'
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
            ];
        }
        return $out;
    }

    /**
     * @return list<string>
     */
    private function parseSections(mixed $raw): array
    {
        if (!is_array($raw)) {
            throw new ValidationException('Невалидни данни.', 'sections');
        }
        $sections = [];
        foreach ($raw as $i => $id) {
            if (!is_string($id) || !in_array($id, self::SECTION_IDS, true)) {
                throw new ValidationException('Невалидни данни.', 'sections.' . $i);
            }
            $sections[] = $id;
        }
        $check = $sections;
        sort($check);
        $expected = self::SECTION_IDS;
        $sortedExpected = $expected;
        sort($sortedExpected);
        if ($check !== $sortedExpected || count($sections) !== count(array_unique($sections))) {
            throw new ValidationException('Невалидни данни.', 'sections');
        }
        return $sections;
    }

    /**
     * @param list<string> $sections
     * @return list<string>
     */
    private function parseHidden(mixed $raw, array $sections): array
    {
        if (!is_array($raw)) {
            throw new ValidationException('Невалидни данни.', 'hidden');
        }
        $allowed = array_fill_keys($sections, true);
        $hidden = [];
        foreach ($raw as $i => $id) {
            if (!is_string($id) || !isset($allowed[$id])) {
                throw new ValidationException('Невалидни данни.', 'hidden.' . $i);
            }
            $hidden[] = $id;
        }
        return array_values(array_unique($hidden));
    }

    /**
     * @return list<int>
     */
    private function parseProductIds(mixed $raw, string $field): array
    {
        if (!is_array($raw)) {
            throw new ValidationException('Невалидни данни.', $field);
        }
        if (count($raw) > 12) {
            throw new ValidationException('Невалидни данни.', $field);
        }
        $ids = [];
        foreach ($raw as $i => $id) {
            if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
                throw new ValidationException('Невалидни данни.', $field . '.' . $i);
            }
            $ids[] = (int) $id;
        }
        if (count($ids) !== count(array_unique($ids))) {
            throw new ValidationException('Невалидни данни.', $field);
        }
        foreach ($ids as $i => $id) {
            $exists = $this->db->one(
                'SELECT id FROM products WHERE id = :id LIMIT 1',
                ['id' => $id]
            );
            if ($exists === null) {
                throw new ValidationException('Невалидни данни.', $field . '.' . $i);
            }
        }
        return $ids;
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $item) {
            if (is_string($item)) {
                $out[] = $item;
            }
        }
        return $out;
    }

    /**
     * @return list<int>
     */
    private function intList(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $item) {
            if (is_int($item) || (is_string($item) && ctype_digit($item))) {
                $out[] = (int) $item;
            }
        }
        return $out;
    }
}
