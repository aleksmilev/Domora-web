<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Clock;
use App\Core\Database;
use App\Services\PriceRule;
use App\Services\Pricing;

final class ProductRepository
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
            'SELECT * FROM products WHERE id = :id LIMIT 1',
            ['id' => $id]
        );
    }

    public function categoryExists(int $id): bool
    {
        return $this->db->one(
            'SELECT id FROM categories WHERE id = :id LIMIT 1',
            ['id' => $id]
        ) !== null;
    }

    /**
     * @return list<array{id: int, name: string, archived: bool}>
     */
    public function categoryOptions(): array
    {
        $rows = $this->db->all(
            'SELECT id, name, archived_at
             FROM categories
             ORDER BY CASE WHEN archived_at IS NULL THEN 0 ELSE 1 END ASC,
                      sort_order ASC, id ASC'
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'archived' => $row['archived_at'] !== null,
            ];
        }
        return $out;
    }

    public function codeExists(string $code, ?int $exceptId = null): bool
    {
        $sql = 'SELECT id FROM products WHERE LOWER(code) = LOWER(:code)';
        $params = ['code' => $code];
        if ($exceptId !== null) {
            $sql .= ' AND id <> :id';
            $params['id'] = $exceptId;
        }
        $sql .= ' LIMIT 1';
        return $this->db->one($sql, $params) !== null;
    }

    public function publicIdOf(int $id): int
    {
        $row = $this->db->one('SELECT public_id FROM products WHERE id = :id', ['id' => $id]);
        return $row === null ? 0 : (int) $row['public_id'];
    }

    public function slugExists(string $slug, ?int $exceptId = null): bool
    {
        $sql = 'SELECT id FROM products WHERE slug = :slug';
        $params = ['slug' => $slug];
        if ($exceptId !== null) {
            $sql .= ' AND id <> :id';
            $params['id'] = $exceptId;
        }
        $sql .= ' LIMIT 1';
        return $this->db->one($sql, $params) !== null;
    }

    public function nextSortOrder(): int
    {
        $max = $this->db->scalar('SELECT MAX(sort_order) FROM products');
        $maxInt = is_numeric($max) ? (int) $max : 0;
        return $maxInt + 10;
    }

    /**
     * @return list<int>
     */
    public function categoryIds(int $productId): array
    {
        $rows = $this->db->all(
            'SELECT category_id FROM product_categories WHERE product_id = :id',
            ['id' => $productId]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = (int) $row['category_id'];
        }
        return $out;
    }

    /**
     * All variants including base (size NULL), ordered.
     *
     * @return list<array<string, mixed>>
     */
    public function variants(int $productId): array
    {
        return $this->db->all(
            'SELECT * FROM product_variants
             WHERE product_id = :id
             ORDER BY CASE WHEN size IS NULL THEN 0 ELSE 1 END ASC,
                      sort_order ASC, id ASC',
            ['id' => $productId]
        );
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    public function specs(int $productId): array
    {
        $rows = $this->db->all(
            'SELECT label, value FROM product_specs
             WHERE product_id = :id
             ORDER BY sort_order ASC, id ASC',
            ['id' => $productId]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'label' => (string) $row['label'],
                'value' => (string) $row['value'],
            ];
        }
        return $out;
    }

    /**
     * @return list<array{imageId: int, role: string, alt: string, sortOrder: int, image: array<string, mixed>}>
     */
    public function images(int $productId, ImageRepository $images): array
    {
        $rows = $this->db->all(
            'SELECT pi.image_id, pi.role, pi.alt, pi.sort_order, i.*
             FROM product_images pi
             INNER JOIN images i ON i.id = pi.image_id
             WHERE pi.product_id = :id
             ORDER BY CASE pi.role WHEN \'main\' THEN 0 ELSE 1 END ASC,
                      pi.sort_order ASC, pi.id ASC',
            ['id' => $productId]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'imageId' => (int) $row['image_id'],
                'role' => (string) $row['role'],
                'alt' => (string) $row['alt'],
                'sortOrder' => (int) $row['sort_order'],
                'image' => $images->toPublic($row),
            ];
        }
        return $out;
    }

    /**
     * @return list<array{
     *   id: int,
     *   slug: string,
     *   name: string,
     *   code: string,
     *   archived: bool,
     *   image: ?array<string, mixed>,
     *   categoryNames: list<string>,
     *   priceFromCents: int,
     *   hasVariants: bool
     * }>
     */
    public function list(string $status, string $q): array
    {
        $sql = 'SELECT p.id, p.public_id, p.slug, p.name, p.code, p.archived_at, p.sort_order,
                       i.path, i.thumb_path, i.width, i.height, i.thumb_width, i.thumb_height,
                       i.is_cutout, i.id AS image_row_id
                FROM products p
                LEFT JOIN product_images pi ON pi.product_id = p.id AND pi.role = \'main\'
                LEFT JOIN images i ON i.id = pi.image_id
                WHERE 1 = 1';
        $params = [];

        if ($status === 'active') {
            $sql .= ' AND p.archived_at IS NULL';
        } elseif ($status === 'archived') {
            $sql .= ' AND p.archived_at IS NOT NULL';
        }

        $q = trim($q);
        if ($q !== '') {
            $escaped = $this->escapeLike($q);
            $sql .= ' AND (p.name LIKE :q ESCAPE :esc OR p.code LIKE :q2 ESCAPE :esc2)';
            $params['q'] = '%' . $escaped . '%';
            $params['q2'] = '%' . $escaped . '%';
            $params['esc'] = '\\';
            $params['esc2'] = '\\';
        }

        $sql .= ' ORDER BY p.sort_order ASC, p.id ASC';
        $rows = $this->db->all($sql, $params);
        if ($rows === []) {
            return [];
        }

        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int) $row['id'];
        }
        [$in, $inParams] = $this->db->inList('pid', $ids);

        $variantRows = $this->db->all(
            "SELECT product_id, size, regular_price_cents, discount_kind, discount_value,
                    discount_display, discount_start, discount_end, made_to_order, sort_order
             FROM product_variants
             WHERE product_id IN {$in}
             ORDER BY product_id ASC, sort_order ASC, id ASC",
            $inParams
        );
        /** @var array<int, list<array<string, mixed>>> $variantsByProduct */
        $variantsByProduct = [];
        foreach ($variantRows as $row) {
            $pid = (int) $row['product_id'];
            $variantsByProduct[$pid][] = [
                'size' => $row['size'] !== null ? (string) $row['size'] : null,
                'rule' => PriceRule::fromVariantRow($row),
                'madeToOrder' => (bool) $row['made_to_order'],
            ];
        }

        $membershipRows = $this->db->all(
            "SELECT pc.product_id, c.name
             FROM product_categories pc
             INNER JOIN categories c ON c.id = pc.category_id
             WHERE pc.product_id IN {$in}
             ORDER BY c.sort_order ASC, c.id ASC",
            $inParams
        );
        /** @var array<int, list<string>> $namesByProduct */
        $namesByProduct = [];
        foreach ($membershipRows as $row) {
            $namesByProduct[(int) $row['product_id']][] = (string) $row['name'];
        }

        $today = $this->clock->todaySofia();
        $out = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $variants = $variantsByProduct[$id] ?? [];
            $display = $this->displayVariants($variants);
            $hasVariants = false;
            foreach ($display as $v) {
                if ($v['size'] !== null) {
                    $hasVariants = true;
                    break;
                }
            }

            $minCents = 0;
            $first = true;
            foreach ($display as $v) {
                /** @var PriceRule $rule */
                $rule = $v['rule'];
                $price = Pricing::calculate($rule, $today)->priceCents;
                if ($first || $price < $minCents) {
                    $minCents = $price;
                    $first = false;
                }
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

            $out[] = [
                'id' => $id,
                'publicId' => (int) $row['public_id'],
                'slug' => (string) $row['slug'],
                'name' => (string) $row['name'],
                'code' => (string) $row['code'],
                'archived' => $row['archived_at'] !== null,
                'image' => $image,
                'categoryNames' => $namesByProduct[$id] ?? [],
                'priceFromCents' => $minCents,
                'hasVariants' => $hasVariants,
            ];
        }

        return $out;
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
                if ($attempt >= 4 || !str_contains($e->getMessage(), 'uq_products_public_id')) {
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
            'INSERT INTO products (
                public_id, slug, code, name, info, description, primary_category_id,
                type_code, firmness_code, height_code, made_to_order, delivery_text,
                default_size, sort_order, search_text, archived_at, created_at, updated_at
             ) VALUES (
                :public_id, :slug, :code, :name, :info, :description, :primary_category_id,
                :type_code, :firmness_code, :height_code, :made_to_order, :delivery_text,
                :default_size, :sort_order, :search_text, NULL, :created_at, :updated_at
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
            'UPDATE products SET
                slug = :slug,
                code = :code,
                name = :name,
                info = :info,
                description = :description,
                primary_category_id = :primary_category_id,
                type_code = :type_code,
                firmness_code = :firmness_code,
                height_code = :height_code,
                made_to_order = :made_to_order,
                delivery_text = :delivery_text,
                default_size = :default_size,
                updated_at = :updated_at
             WHERE id = :id',
            $fields
        );
    }

    /**
     * @param list<int> $categoryIds
     */
    public function replaceCategories(int $productId, array $categoryIds): void
    {
        $before = array_map('intval', array_column($this->db->all(
            'SELECT category_id FROM product_categories WHERE product_id = :id',
            ['id' => $productId]
        ), 'category_id'));
        $this->db->run(
            'DELETE FROM product_categories WHERE product_id = :id',
            ['id' => $productId]
        );
        foreach ($categoryIds as $categoryId) {
            $this->db->run(
                'INSERT INTO product_categories (product_id, category_id) VALUES (:p, :c)',
                ['p' => $productId, 'c' => $categoryId]
            );
        }
        // Membership is also edited in the category editor: move the version of
        // every category gained or lost so a stale category editor cannot undo it.
        $changed = array_values(array_unique(array_merge(
            array_diff($before, $categoryIds),
            array_diff($categoryIds, $before)
        )));
        foreach ($changed as $categoryId) {
            $this->db->run(
                'UPDATE categories SET updated_at = :at WHERE id = :id',
                ['at' => $this->clock->nowDb(), 'id' => $categoryId]
            );
        }
    }

    /**
     * @param array<string, mixed> $columns from ProductModel::ruleToColumns
     */
    public function upsertBaseVariant(int $productId, array $columns, bool $madeToOrder): void
    {
        $existing = $this->db->one(
            'SELECT id FROM product_variants WHERE product_id = :p AND size IS NULL LIMIT 1',
            ['p' => $productId]
        );
        if ($existing === null) {
            $this->db->insert(
                'INSERT INTO product_variants (
                    product_id, size, regular_price_cents, discount_kind, discount_value,
                    discount_display, discount_start, discount_end, made_to_order, sort_order
                 ) VALUES (
                    :product_id, NULL, :regular_price_cents, :discount_kind, :discount_value,
                    :discount_display, :discount_start, :discount_end, :made_to_order, 0
                 )',
                array_merge($columns, [
                    'product_id' => $productId,
                    'made_to_order' => $madeToOrder ? 1 : 0,
                ])
            );
            return;
        }

        $this->db->run(
            'UPDATE product_variants SET
                regular_price_cents = :regular_price_cents,
                discount_kind = :discount_kind,
                discount_value = :discount_value,
                discount_display = :discount_display,
                discount_start = :discount_start,
                discount_end = :discount_end,
                made_to_order = :made_to_order,
                sort_order = 0
             WHERE id = :id',
            array_merge($columns, [
                'made_to_order' => $madeToOrder ? 1 : 0,
                'id' => (int) $existing['id'],
            ])
        );
    }

    /**
     * Sync sized variants by size: update existing ids, insert new, delete removed.
     *
     * @param list<array{size: string, madeToOrder: bool, rule: array<string, mixed>}> $variants
     */
    public function syncSizedVariants(int $productId, array $variants): void
    {
        $existingRows = $this->db->all(
            'SELECT id, size FROM product_variants
             WHERE product_id = :p AND size IS NOT NULL',
            ['p' => $productId]
        );
        /** @var array<string, int> $bySize */
        $bySize = [];
        foreach ($existingRows as $row) {
            $bySize[(string) $row['size']] = (int) $row['id'];
        }

        $keep = [];
        foreach ($variants as $i => $variant) {
            $size = (string) $variant['size'];
            $columns = \App\Services\ProductModel::ruleToColumns($variant['rule']);
            $madeToOrder = !empty($variant['madeToOrder']) ? 1 : 0;
            $sort = $i + 1;

            if (isset($bySize[$size])) {
                $id = $bySize[$size];
                $keep[$id] = true;
                $this->db->run(
                    'UPDATE product_variants SET
                        regular_price_cents = :regular_price_cents,
                        discount_kind = :discount_kind,
                        discount_value = :discount_value,
                        discount_display = :discount_display,
                        discount_start = :discount_start,
                        discount_end = :discount_end,
                        made_to_order = :made_to_order,
                        sort_order = :sort_order
                     WHERE id = :id',
                    array_merge($columns, [
                        'made_to_order' => $madeToOrder,
                        'sort_order' => $sort,
                        'id' => $id,
                    ])
                );
            } else {
                $this->db->insert(
                    'INSERT INTO product_variants (
                        product_id, size, regular_price_cents, discount_kind, discount_value,
                        discount_display, discount_start, discount_end, made_to_order, sort_order
                     ) VALUES (
                        :product_id, :size, :regular_price_cents, :discount_kind, :discount_value,
                        :discount_display, :discount_start, :discount_end, :made_to_order, :sort_order
                     )',
                    array_merge($columns, [
                        'product_id' => $productId,
                        'size' => $size,
                        'made_to_order' => $madeToOrder,
                        'sort_order' => $sort,
                    ])
                );
            }
        }

        foreach ($bySize as $size => $id) {
            if (!isset($keep[$id])) {
                $this->db->run('DELETE FROM product_variants WHERE id = :id', ['id' => $id]);
            }
        }
    }

    /**
     * @param list<array{label: string, value: string}> $specs
     */
    public function replaceSpecs(int $productId, array $specs): void
    {
        $this->db->run('DELETE FROM product_specs WHERE product_id = :id', ['id' => $productId]);
        foreach ($specs as $i => $spec) {
            $this->db->insert(
                'INSERT INTO product_specs (product_id, label, value, sort_order)
                 VALUES (:p, :label, :value, :sort)',
                [
                    'p' => $productId,
                    'label' => (string) $spec['label'],
                    'value' => (string) $spec['value'],
                    'sort' => $i,
                ]
            );
        }
    }

    /**
     * @param array{imageId: int, alt: string}|null $main
     * @param list<array{imageId: int, alt: string}> $gallery
     */
    public function replaceImages(int $productId, ?array $main, array $gallery): void
    {
        $this->db->run('DELETE FROM product_images WHERE product_id = :id', ['id' => $productId]);
        if ($main !== null) {
            $this->db->insert(
                'INSERT INTO product_images (product_id, image_id, role, alt, sort_order)
                 VALUES (:p, :image_id, \'main\', :alt, 0)',
                [
                    'p' => $productId,
                    'image_id' => (int) $main['imageId'],
                    'alt' => (string) $main['alt'],
                ]
            );
        }
        foreach ($gallery as $i => $item) {
            $this->db->insert(
                'INSERT INTO product_images (product_id, image_id, role, alt, sort_order)
                 VALUES (:p, :image_id, \'gallery\', :alt, :sort)',
                [
                    'p' => $productId,
                    'image_id' => (int) $item['imageId'],
                    'alt' => (string) $item['alt'],
                    'sort' => $i + 1,
                ]
            );
        }
    }

    public function setArchived(int $id, bool $archived): void
    {
        $this->db->run(
            'UPDATE products SET archived_at = :at, updated_at = :updated WHERE id = :id',
            [
                'at' => $archived ? $this->clock->nowDb() : null,
                'updated' => $this->clock->nowDb(),
                'id' => $id,
            ]
        );
    }

    private function escapeLike(string $value): string
    {
        return str_replace(
            ['\\', '%', '_'],
            ['\\\\', '\\%', '\\_'],
            $value
        );
    }

    /**
     * @param list<array<string, mixed>> $variants
     * @return list<array<string, mixed>>
     */
    private function displayVariants(array $variants): array
    {
        $sized = [];
        $base = null;
        foreach ($variants as $variant) {
            if ($variant['size'] === null) {
                $base = $variant;
            } else {
                $sized[] = $variant;
            }
        }
        if ($sized !== []) {
            return $sized;
        }
        return $base !== null ? [$base] : [];
    }
}
