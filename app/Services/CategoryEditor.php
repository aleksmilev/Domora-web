<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\ConflictException;
use App\Core\Database;
use App\Core\NotFoundException;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\AuditLog;
use App\Models\CatalogRepository;
use App\Models\CategoryRepository;
use App\Models\ImageRepository;

final class CategoryEditor
{
    public function __construct(
        private Database $db,
        private CategoryRepository $categories,
        private CatalogRepository $catalog,
        private ImageRepository $images,
        private AuditLog $audit,
        private CacheInvalidator $cache,
        private Clock $clock,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $out = [];
        foreach ($this->categories->listRows() as $row) {
            $out[] = $this->toListItem($row);
        }
        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function load(int $id): array
    {
        $row = $this->categories->find($id);
        if ($row === null) {
            throw new NotFoundException('Категорията не е намерена.');
        }
        $item = $this->toListItem($this->enrichRow($row));
        $item['productIds'] = $this->categories->productIds($id);
        $item['products'] = $this->categories->checklistProducts($this->images);
        return $item;
    }

    /**
     * @return array<string, mixed>
     */
    public function blank(): array
    {
        return [
            'id' => null,
            'slug' => '',
            'name' => '',
            'description' => '',
            'image' => null,
            'alt' => '',
            'archived' => false,
            'activeProductCount' => 0,
            'updatedAt' => null,
            'productIds' => [],
            'products' => $this->categories->checklistProducts($this->images),
        ];
    }

    /**
     * @param array<string, mixed> $json
     * @return array{id: int, slug: string, url: string}
     */
    public function save(?int $id, array $json, int $adminId): array
    {
        $isCreate = $id === null;
        $existing = null;
        if (!$isCreate) {
            $existing = $this->categories->find($id);
            if ($existing === null) {
                throw new NotFoundException('Категорията не е намерена.');
            }
            $incoming = (string) ($json['updatedAt'] ?? '');
            if ($incoming !== (string) $existing['updated_at']) {
                throw new ConflictException(
                    'Записът е променен от друг потребител. Презаредете и опитайте отново.'
                );
            }
        }

        $name = Validator::text(
            $json['name'] ?? null,
            'Име на категорията',
            100,
            'name'
        );
        $description = Validator::text(
            $json['description'] ?? null,
            'Описание',
            1200,
            'description'
        );

        try {
            $slug = Validator::slug($json['slug'] ?? null, 'URL адрес', 80);
        } catch (ValidationException $e) {
            throw new ValidationException(
                'Изберете уникален URL адрес с латински букви, цифри и тирета.',
                'slug'
            );
        }
        if (in_array($slug, Attributes::RESERVED_CATEGORY_SLUGS, true)) {
            throw new ValidationException(
                'Изберете уникален URL адрес с латински букви, цифри и тирета.',
                'slug'
            );
        }
        if ($this->categories->slugExists($slug, $id)) {
            throw new ValidationException(
                'Изберете уникален URL адрес с латински букви, цифри и тирета.',
                'slug'
            );
        }

        $imageId = null;
        if (array_key_exists('imageId', $json) && $json['imageId'] !== null && $json['imageId'] !== '') {
            $raw = $json['imageId'];
            if (is_string($raw) && ctype_digit($raw)) {
                $raw = (int) $raw;
            }
            if (!is_int($raw) || $raw < 1 || $this->images->find($raw) === null) {
                throw new ValidationException('Невалидни данни.', 'imageId');
            }
            $imageId = $raw;
        }
        $alt = Validator::text(
            $json['alt'] ?? '',
            'Алтернативен текст',
            250,
            'alt',
            false
        );

        $rawProductIds = $json['productIds'] ?? [];
        if (!is_array($rawProductIds)) {
            throw new ValidationException('Невалидни данни.', 'productIds');
        }
        /** @var list<int> $productIds */
        $productIds = [];
        foreach ($rawProductIds as $i => $pid) {
            if (!is_int($pid) && !(is_string($pid) && ctype_digit($pid))) {
                throw new ValidationException('Невалидни данни.', 'productIds.' . $i);
            }
            $productIds[] = (int) $pid;
        }
        $productIds = array_values(array_unique($productIds));
        $allProducts = array_fill_keys($this->categories->allProductIds(), true);
        foreach ($productIds as $i => $pid) {
            if (!isset($allProducts[$pid])) {
                throw new ValidationException('Невалидни данни.', 'productIds.' . $i);
            }
        }
        $selected = array_fill_keys($productIds, true);

        $now = $this->clock->nowDb();
        $categoryId = 0;
        $affectedProducts = [];

        $this->db->transaction(function () use (
            $isCreate,
            $id,
            $name,
            $slug,
            $description,
            $imageId,
            $alt,
            $selected,
            $adminId,
            $now,
            &$categoryId,
            &$affectedProducts
        ): void {
            if ($isCreate) {
                $categoryId = $this->categories->insert([
                    'slug' => $slug,
                    'name' => $name,
                    'description' => $description,
                    'image_id' => $imageId,
                    'image_alt' => $alt,
                    'sort_order' => $this->categories->nextSortOrder(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $categoryId = (int) $id;
                $this->categories->update($categoryId, [
                    'slug' => $slug,
                    'name' => $name,
                    'description' => $description,
                    'image_id' => $imageId,
                    'image_alt' => $alt,
                    'updated_at' => $now,
                ]);
            }

            foreach ($this->categories->allProductIds() as $productId) {
                $has = $this->categories->hasMembership($productId, $categoryId);
                $want = isset($selected[$productId]);
                if ($has === $want) {
                    continue;
                }
                $product = $this->categories->productRow($productId);
                if ($product === null) {
                    continue;
                }
                $primary = $product['primary_category_id'] !== null
                    ? (int) $product['primary_category_id']
                    : null;

                if ($want) {
                    $this->categories->addMembership($productId, $categoryId);
                    if ($primary === null) {
                        $this->categories->setPrimary($productId, $categoryId);
                    }
                } else {
                    $this->categories->removeMembership($productId, $categoryId);
                    if ($primary === $categoryId) {
                        $this->categories->setPrimary(
                            $productId,
                            $this->categories->firstMembershipCategoryId($productId)
                        );
                    }
                }
                $affectedProducts[] = $productId;
            }

            $this->audit->record(
                $adminId,
                $isCreate ? 'category_create' : 'category_update',
                'category',
                $categoryId,
                'Категория: ' . $name,
                null
            );
        });

        foreach (array_unique($affectedProducts) as $pid) {
            $this->catalog->reindexSearchText($pid);
        }

        $this->cache->purgeAll();

        return [
            'id' => $categoryId,
            'slug' => $slug,
            'publicId' => $this->categories->publicIdOf($categoryId),
            'url' => '/category/' . $this->categories->publicIdOf($categoryId),
        ];
    }

    public function setArchived(int $id, bool $archived, int $adminId): void
    {
        $row = $this->categories->find($id);
        if ($row === null) {
            throw new NotFoundException('Категорията не е намерена.');
        }
        $name = (string) $row['name'];

        $this->db->transaction(function () use ($id, $archived, $adminId, $name): void {
            $this->categories->setArchived($id, $archived);
            $this->audit->record(
                $adminId,
                $archived ? 'category_archive' : 'category_restore',
                'category',
                $id,
                ($archived ? 'Архивирана категория: ' : 'Възстановена категория: ') . $name,
                null
            );
        });

        $this->cache->purgeAll();
    }

    /**
     * @param list<mixed> $ids
     */
    public function reorder(array $ids, int $adminId): void
    {
        /** @var list<int> $ordered */
        $ordered = [];
        foreach ($ids as $i => $id) {
            if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
                throw new ValidationException('Невалидни данни.', 'ids.' . $i);
            }
            $ordered[] = (int) $id;
        }
        $ordered = array_values(array_unique($ordered));
        $active = $this->categories->activeIds();
        sort($active);
        $check = $ordered;
        sort($check);
        if ($check !== $active) {
            throw new ValidationException('Невалидни данни.', 'ids');
        }

        $this->db->transaction(function () use ($ordered, $adminId): void {
            $this->categories->setActiveOrder($ordered);
            $this->audit->record(
                $adminId,
                'category_reorder',
                'category',
                null,
                'Променена подредба на категориите',
                null
            );
        });

        $this->cache->purgeAll();
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function toListItem(array $row): array
    {
        $image = null;
        if (($row['path'] ?? null) !== null && $row['path'] !== '') {
            $image = [
                'id' => (int) ($row['image_row_id'] ?? $row['image_id'] ?? 0),
                'url' => upload_url((string) $row['path']),
                'thumbUrl' => upload_url((string) $row['thumb_path']),
                'width' => (int) $row['width'],
                'height' => (int) $row['height'],
                'thumbWidth' => (int) $row['thumb_width'],
                'thumbHeight' => (int) $row['thumb_height'],
                'isCutout' => (bool) $row['is_cutout'],
            ];
        } elseif (($row['image_id'] ?? null) !== null) {
            $img = $this->images->find((int) $row['image_id']);
            if ($img !== null) {
                $image = $this->images->toPublic($img);
            }
        }

        return [
            'id' => (int) $row['id'],
            'publicId' => (int) $row['public_id'],
            'slug' => (string) $row['slug'],
            'name' => (string) $row['name'],
            'description' => (string) $row['description'],
            'image' => $image,
            'alt' => (string) ($row['image_alt'] ?? ''),
            'archived' => ($row['archived_at'] ?? null) !== null,
            'activeProductCount' => (int) ($row['active_product_count'] ?? 0),
            'updatedAt' => (string) $row['updated_at'],
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function enrichRow(array $row): array
    {
        if (($row['image_id'] ?? null) !== null) {
            $img = $this->images->find((int) $row['image_id']);
            if ($img !== null) {
                $row['path'] = $img['path'];
                $row['thumb_path'] = $img['thumb_path'];
                $row['width'] = $img['width'];
                $row['height'] = $img['height'];
                $row['thumb_width'] = $img['thumb_width'];
                $row['thumb_height'] = $img['thumb_height'];
                $row['is_cutout'] = $img['is_cutout'];
                $row['image_row_id'] = $img['id'];
            }
        }
        $row['active_product_count'] = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM product_categories pc
             INNER JOIN products p ON p.id = pc.product_id
             WHERE pc.category_id = :id AND p.archived_at IS NULL',
            ['id' => (int) $row['id']]
        );
        return $row;
    }
}
