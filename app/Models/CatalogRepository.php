<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\CatalogSearch;
use App\Services\CatalogSnapshot;
use App\Services\PriceRule;

final class CatalogRepository
{
    public function __construct(private Database $db)
    {
    }

    /** Loaded once per web request (a request is a fresh process); never reused by CLI scripts or tests. */
    private ?CatalogSnapshot $snapshotMemo = null;

    public function activeSnapshot(): CatalogSnapshot
    {
        if (PHP_SAPI === 'cli') {
            return $this->loadActiveSnapshot();
        }
        return $this->snapshotMemo ??= $this->loadActiveSnapshot();
    }

    private function loadActiveSnapshot(): CatalogSnapshot
    {
        $categoryRows = $this->db->all(
            'SELECT c.id, c.public_id, c.slug, c.name, c.description, c.image_alt, c.sort_order,
                    i.path AS image_path, i.thumb_path, i.width, i.height,
                    i.thumb_width, i.thumb_height, i.is_cutout
             FROM categories c
             LEFT JOIN images i ON i.id = c.image_id
             WHERE c.archived_at IS NULL
             ORDER BY c.sort_order ASC, c.id ASC'
        );

        $categories = [];
        foreach ($categoryRows as $row) {
            $categories[] = $this->mapCategory($row);
        }

        $productRows = $this->db->all(
            'SELECT p.id, p.public_id, p.slug, p.code, p.name, p.info, p.description,
                    p.primary_category_id, p.type_code, p.firmness_code, p.height_code,
                    p.made_to_order, p.delivery_text, p.default_size, p.sort_order, p.search_text,
                    p.updated_at,
                    i.path AS image_path, i.thumb_path, i.width, i.height,
                    i.thumb_width, i.thumb_height, i.is_cutout, pi.alt AS image_alt
             FROM products p
             LEFT JOIN product_images pi ON pi.product_id = p.id AND pi.role = \'main\'
             LEFT JOIN images i ON i.id = pi.image_id
             WHERE p.archived_at IS NULL
             ORDER BY p.sort_order ASC, p.id ASC'
        );

        $productIds = [];
        foreach ($productRows as $row) {
            $productIds[] = (int) $row['id'];
        }

        if ($productIds === []) {
            $variantRows = $this->db->all('SELECT * FROM product_variants WHERE 1 = 0');
            $membershipRows = $this->db->all('SELECT * FROM product_categories WHERE 1 = 0');
        } else {
            [$in, $params] = $this->db->inList('pid', $productIds);
            $variantRows = $this->db->all(
                "SELECT id, product_id, size, regular_price_cents, discount_kind, discount_value,
                        discount_display, discount_start, discount_end, made_to_order, sort_order
                 FROM product_variants
                 WHERE product_id IN {$in}
                 ORDER BY product_id ASC, sort_order ASC, id ASC",
                $params
            );
            $membershipRows = $this->db->all(
                "SELECT product_id, category_id
                 FROM product_categories
                 WHERE product_id IN {$in}",
                $params
            );
        }

        /** @var array<int, list<array<string, mixed>>> $variantsByProduct */
        $variantsByProduct = [];
        foreach ($variantRows as $row) {
            $pid = (int) $row['product_id'];
            $variantsByProduct[$pid][] = [
                'id' => (int) $row['id'],
                'size' => $row['size'] !== null ? (string) $row['size'] : null,
                'rule' => PriceRule::fromVariantRow($row),
                'madeToOrder' => (bool) $row['made_to_order'],
                'sortOrder' => (int) $row['sort_order'],
            ];
        }

        /** @var array<int, list<int>> $categoryIdsByProduct */
        $categoryIdsByProduct = [];
        foreach ($membershipRows as $row) {
            $pid = (int) $row['product_id'];
            $categoryIdsByProduct[$pid][] = (int) $row['category_id'];
        }

        $products = [];
        foreach ($productRows as $row) {
            $id = (int) $row['id'];
            $products[] = [
                'id' => $id,
                'publicId' => (int) $row['public_id'],
                'slug' => (string) $row['slug'],
                'code' => (string) $row['code'],
                'name' => (string) $row['name'],
                'info' => (string) $row['info'],
                'description' => (string) $row['description'],
                'primaryCategoryId' => $row['primary_category_id'] !== null
                    ? (int) $row['primary_category_id']
                    : null,
                'typeCode' => $row['type_code'] !== null ? (string) $row['type_code'] : null,
                'firmnessCode' => $row['firmness_code'] !== null ? (string) $row['firmness_code'] : null,
                'heightCode' => $row['height_code'] !== null ? (string) $row['height_code'] : null,
                'madeToOrder' => (bool) $row['made_to_order'],
                'deliveryText' => (string) $row['delivery_text'],
                'defaultSize' => $row['default_size'] !== null ? (string) $row['default_size'] : null,
                'sortOrder' => (int) $row['sort_order'],
                'searchText' => (string) $row['search_text'],
                'updatedAt' => (string) $row['updated_at'],
                'image' => $this->mapImage($row, (string) ($row['image_alt'] ?? '')),
                'variants' => $variantsByProduct[$id] ?? [],
                'categoryIds' => $categoryIdsByProduct[$id] ?? [],
            ];
        }

        return new CatalogSnapshot($categories, $products);
    }

    /**
     * Recompute products.search_text for one product or all products.
     * @return int number of products updated
     */
    public function reindexSearchText(?int $productId = null): int
    {
        $sql = 'SELECT p.id, p.name, p.info, p.description, p.code, p.primary_category_id,
                       c.name AS category_name
                FROM products p
                LEFT JOIN categories c ON c.id = p.primary_category_id';
        $params = [];
        if ($productId !== null) {
            $sql .= ' WHERE p.id = :id';
            $params['id'] = $productId;
        }
        $sql .= ' ORDER BY p.id ASC';

        $rows = $this->db->all($sql, $params);
        if ($rows === []) {
            return 0;
        }

        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int) $row['id'];
        }
        [$in, $inParams] = $this->db->inList('pid', $ids);

        $sizeRows = $this->db->all(
            "SELECT product_id, size FROM product_variants
             WHERE product_id IN {$in} AND size IS NOT NULL
             ORDER BY product_id ASC, sort_order ASC, id ASC",
            $inParams
        );
        $specRows = $this->db->all(
            "SELECT product_id, value FROM product_specs
             WHERE product_id IN {$in}
             ORDER BY product_id ASC, sort_order ASC, id ASC",
            $inParams
        );

        /** @var array<int, list<string>> $sizesByProduct */
        $sizesByProduct = [];
        foreach ($sizeRows as $row) {
            $sizesByProduct[(int) $row['product_id']][] = (string) $row['size'];
        }
        /** @var array<int, list<string>> $specsByProduct */
        $specsByProduct = [];
        foreach ($specRows as $row) {
            $specsByProduct[(int) $row['product_id']][] = (string) $row['value'];
        }

        $updated = 0;
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $text = CatalogSearch::buildSearchText(
                [
                    'name' => (string) $row['name'],
                    'info' => (string) $row['info'],
                    'description' => (string) $row['description'],
                    'code' => (string) $row['code'],
                ],
                (string) ($row['category_name'] ?? ''),
                $sizesByProduct[$id] ?? [],
                $specsByProduct[$id] ?? []
            );
            $this->db->run(
                'UPDATE products SET search_text = :t WHERE id = :id',
                ['t' => $text, 'id' => $id]
            );
            $updated++;
        }
        return $updated;
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    public function specsFor(int $productId): array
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
     * Gallery images with main first, then gallery role by sort_order.
     *
     * @return list<array<string, mixed>>
     */
    public function galleryFor(int $productId): array
    {
        $rows = $this->db->all(
            'SELECT pi.role, pi.alt, pi.sort_order,
                    i.path AS image_path, i.thumb_path, i.width, i.height,
                    i.thumb_width, i.thumb_height, i.is_cutout
             FROM product_images pi
             INNER JOIN images i ON i.id = pi.image_id
             WHERE pi.product_id = :id
             ORDER BY CASE pi.role WHEN \'main\' THEN 0 ELSE 1 END ASC,
                      pi.sort_order ASC, pi.id ASC',
            ['id' => $productId]
        );
        $out = [];
        foreach ($rows as $row) {
            $image = $this->mapImage($row, (string) $row['alt']);
            if ($image !== null) {
                $out[] = $image;
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function mapCategory(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'publicId' => (int) $row['public_id'],
            'slug' => (string) $row['slug'],
            'name' => (string) $row['name'],
            'description' => (string) $row['description'],
            'sortOrder' => (int) $row['sort_order'],
            'imageAlt' => (string) $row['image_alt'],
            'image' => $this->mapImage($row, (string) $row['image_alt']),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    private function mapImage(array $row, string $alt): ?array
    {
        if (($row['image_path'] ?? null) === null || $row['image_path'] === '') {
            return null;
        }
        return [
            'path' => (string) $row['image_path'],
            'thumbPath' => (string) $row['thumb_path'],
            'width' => (int) $row['width'],
            'height' => (int) $row['height'],
            'thumbWidth' => (int) $row['thumb_width'],
            'thumbHeight' => (int) $row['thumb_height'],
            'isCutout' => (bool) $row['is_cutout'],
            'alt' => $alt,
        ];
    }
}
