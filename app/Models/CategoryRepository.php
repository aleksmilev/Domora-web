<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Clock;
use App\Core\Database;

final class CategoryRepository
{
    public function __construct(
        private Database $db,
        private Clock $clock,
    ) {
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->one(
            'SELECT * FROM categories WHERE id = :id LIMIT 1',
            ['id' => $id]
        );
    }

    public function publicIdOf(int $id): int
    {
        $row = $this->db->one('SELECT public_id FROM categories WHERE id = :id', ['id' => $id]);
        return $row === null ? 0 : (int) $row['public_id'];
    }

    public function slugExists(string $slug, ?int $exceptId = null): bool
    {
        $sql = 'SELECT id FROM categories WHERE slug = :slug';
        $params = ['slug' => $slug];
        if ($exceptId !== null) {
            $sql .= ' AND id <> :id';
            $params['id'] = $exceptId;
        }
        $sql .= ' LIMIT 1';
        return $this->db->one($sql, $params) !== null;
    }

    /**
     * Active first by sort_order, then archived.
     *
     * @return list<array<string, mixed>>
     */
    public function listRows(): array
    {
        return $this->db->all(
            'SELECT c.*, i.path, i.thumb_path, i.width, i.height, i.thumb_width, i.thumb_height,
                    i.is_cutout, i.id AS image_row_id,
                    (SELECT COUNT(*) FROM product_categories pc
                      INNER JOIN products p ON p.id = pc.product_id
                      WHERE pc.category_id = c.id AND p.archived_at IS NULL) AS active_product_count
             FROM categories c
             LEFT JOIN images i ON i.id = c.image_id
             ORDER BY CASE WHEN c.archived_at IS NULL THEN 0 ELSE 1 END ASC,
                      c.sort_order ASC, c.id ASC'
        );
    }

    /**
     * @return list<int>
     */
    public function activeIds(): array
    {
        $rows = $this->db->all(
            'SELECT id FROM categories WHERE archived_at IS NULL ORDER BY sort_order ASC, id ASC'
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = (int) $row['id'];
        }
        return $out;
    }

    /**
     * @return list<int>
     */
    public function productIds(int $categoryId): array
    {
        $rows = $this->db->all(
            'SELECT product_id FROM product_categories WHERE category_id = :id',
            ['id' => $categoryId]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = (int) $row['product_id'];
        }
        return $out;
    }

    /**
     * All products for the editor checklist.
     *
     * @return list<array{id: int, name: string, code: string, image: ?array<string, mixed>, archived: bool}>
     */
    public function checklistProducts(ImageRepository $images): array
    {
        $rows = $this->db->all(
            'SELECT p.id, p.name, p.code, p.archived_at,
                    i.path, i.thumb_path, i.width, i.height, i.thumb_width, i.thumb_height,
                    i.is_cutout, i.id AS image_row_id
             FROM products p
             LEFT JOIN product_images pi ON pi.product_id = p.id AND pi.role = \'main\'
             LEFT JOIN images i ON i.id = pi.image_id
             ORDER BY p.sort_order ASC, p.id ASC'
        );
        $out = [];
        foreach ($rows as $row) {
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
            $out[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'code' => (string) $row['code'],
                'image' => $image,
                'archived' => $row['archived_at'] !== null,
            ];
        }
        return $out;
    }

    public function nextSortOrder(): int
    {
        $max = $this->db->scalar(
            'SELECT MAX(sort_order) FROM categories WHERE archived_at IS NULL'
        );
        $maxInt = is_numeric($max) ? (int) $max : 0;
        return $maxInt + 10;
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function insert(array $fields): int
    {
        for ($attempt = 0;; $attempt++) {
            $fields['public_id'] = random_int(100000000, 999999999);
            try {
                return $this->insertRow($fields);
            } catch (\PDOException $e) {
                if ($attempt >= 4 || !str_contains($e->getMessage(), 'uq_categories_public_id')) {
                    throw $e;
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function insertRow(array $fields): int
    {
        return $this->db->insert(
            'INSERT INTO categories (
                public_id, slug, name, description, image_id, image_alt, sort_order,
                archived_at, created_at, updated_at
             ) VALUES (
                :public_id, :slug, :name, :description, :image_id, :image_alt, :sort_order,
                NULL, :created_at, :updated_at
             )',
            $fields
        );
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function update(int $id, array $fields): void
    {
        $fields['id'] = $id;
        $this->db->run(
            'UPDATE categories SET
                slug = :slug,
                name = :name,
                description = :description,
                image_id = :image_id,
                image_alt = :image_alt,
                updated_at = :updated_at
             WHERE id = :id',
            $fields
        );
    }

    public function setArchived(int $id, bool $archived): void
    {
        $this->db->run(
            'UPDATE categories SET archived_at = :at, updated_at = :updated WHERE id = :id',
            [
                'at' => $archived ? $this->clock->nowDb() : null,
                'updated' => $this->clock->nowDb(),
                'id' => $id,
            ]
        );
    }

    /**
     * @param list<int> $orderedActiveIds
     */
    public function setActiveOrder(array $orderedActiveIds): void
    {
        foreach ($orderedActiveIds as $i => $id) {
            $this->db->run(
                'UPDATE categories SET sort_order = :ord, updated_at = :at WHERE id = :id AND archived_at IS NULL',
                [
                    'ord' => $i * 10,
                    'at' => $this->clock->nowDb(),
                    'id' => $id,
                ]
            );
        }
    }

    public function addMembership(int $productId, int $categoryId): void
    {
        $this->db->run(
            'INSERT IGNORE INTO product_categories (product_id, category_id) VALUES (:p, :c)',
            ['p' => $productId, 'c' => $categoryId]
        );
        $this->touchProduct($productId);
    }

    public function removeMembership(int $productId, int $categoryId): void
    {
        $this->db->run(
            'DELETE FROM product_categories WHERE product_id = :p AND category_id = :c',
            ['p' => $productId, 'c' => $categoryId]
        );
        $this->touchProduct($productId);
    }

    /**
     * Membership is part of the product editor's data, so changing it here
     * must move the product's version, or a stale product editor would
     * silently undo it on its next save.
     */
    private function touchProduct(int $productId): void
    {
        $this->db->run(
            'UPDATE products SET updated_at = :at WHERE id = :id',
            ['at' => $this->clock->nowDb(), 'id' => $productId]
        );
    }

    public function setPrimary(int $productId, ?int $categoryId): void
    {
        $this->db->run(
            'UPDATE products SET primary_category_id = :c, updated_at = :at WHERE id = :id',
            [
                'c' => $categoryId,
                'at' => $this->clock->nowDb(),
                'id' => $productId,
            ]
        );
    }

    /**
     * First remaining membership by category sort_order, or null.
     */
    public function firstMembershipCategoryId(int $productId): ?int
    {
        $row = $this->db->one(
            'SELECT c.id
             FROM product_categories pc
             INNER JOIN categories c ON c.id = pc.category_id
             WHERE pc.product_id = :p
             ORDER BY CASE WHEN c.archived_at IS NULL THEN 0 ELSE 1 END ASC,
                      c.sort_order ASC, c.id ASC
             LIMIT 1',
            ['p' => $productId]
        );
        return $row === null ? null : (int) $row['id'];
    }

    /** @return array<string, mixed>|null */
    public function productRow(int $productId): ?array
    {
        return $this->db->one(
            'SELECT id, primary_category_id FROM products WHERE id = :id LIMIT 1',
            ['id' => $productId]
        );
    }

    /**
     * @return list<int>
     */
    public function allProductIds(): array
    {
        $rows = $this->db->all('SELECT id FROM products ORDER BY id ASC');
        $out = [];
        foreach ($rows as $row) {
            $out[] = (int) $row['id'];
        }
        return $out;
    }

    public function hasMembership(int $productId, int $categoryId): bool
    {
        return $this->db->one(
            'SELECT product_id FROM product_categories
             WHERE product_id = :p AND category_id = :c LIMIT 1',
            ['p' => $productId, 'c' => $categoryId]
        ) !== null;
    }
}
