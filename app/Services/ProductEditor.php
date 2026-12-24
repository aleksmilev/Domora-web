<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\ConflictException;
use App\Core\Database;
use App\Core\NotFoundException;
use App\Models\AuditLog;
use App\Models\CatalogRepository;
use App\Models\ImageRepository;
use App\Models\ProductRepository;

final class ProductEditor
{
    public function __construct(
        private Database $db,
        private ProductRepository $products,
        private CatalogRepository $catalog,
        private ImageRepository $images,
        private AuditLog $audit,
        private CacheInvalidator $cache,
        private Clock $clock,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function load(int $id): array
    {
        $row = $this->products->find($id);
        if ($row === null) {
            throw new NotFoundException('Продуктът не е намерен.');
        }
        return $this->toEditorJson($row);
    }

    /**
     * @return array<string, mixed>
     */
    public function blank(?int $categoryId): array
    {
        return ProductModel::blankEditor($categoryId);
    }

    /**
     * @return array<string, mixed>
     */
    public function duplicateDraft(int $id): array
    {
        $json = $this->load($id);
        $json['id'] = null;
        $json['slug'] = null;
        $json['updatedAt'] = null;
        $json['archived'] = false;
        $json['name'] = (string) $json['name'] . ' (копие)';

        $baseCode = (string) $json['code'] . '-COPY';
        $code = $baseCode;
        $n = 2;
        while ($this->products->codeExists($code)) {
            $code = $baseCode . '-' . $n;
            $n++;
        }
        $json['code'] = $code;

        return $json;
    }

    /**
     * @param array<string, mixed> $json
     * @return array{id: int, slug: string, updatedAt: string}
     */
    public function save(?int $id, array $json, int $adminId): array
    {
        $isCreate = $id === null;
        $existing = null;
        if (!$isCreate) {
            $existing = $this->products->find($id);
            if ($existing === null) {
                throw new NotFoundException('Продуктът не е намерен.');
            }
            $incomingUpdatedAt = (string) ($json['updatedAt'] ?? '');
            if ($incomingUpdatedAt !== (string) $existing['updated_at']) {
                throw new ConflictException(
                    'Записът е променен от друг потребител. Презаредете и опитайте отново.'
                );
            }
        }

        $name = (string) ($json['name'] ?? '');
        $code = (string) ($json['code'] ?? '');
        $info = (string) ($json['info'] ?? '');
        $description = (string) ($json['description'] ?? '');
        $deliveryText = (string) ($json['deliveryText'] ?? '');
        $madeToOrder = !empty($json['madeToOrder']);
        $typeCode = $this->nullableCode($json['typeCode'] ?? null);
        $firmnessCode = $this->nullableCode($json['firmnessCode'] ?? null);
        $heightCode = $this->nullableCode($json['heightCode'] ?? null);

        /** @var list<int> $categoryIds */
        $categoryIds = [];
        foreach (($json['categoryIds'] ?? []) as $cid) {
            $categoryIds[] = (int) $cid;
        }
        $categoryIds = array_values(array_unique($categoryIds));

        $primary = array_key_exists('primaryCategoryId', $json) && $json['primaryCategoryId'] !== null
            ? (int) $json['primaryCategoryId']
            : null;
        if ($primary !== null && !in_array($primary, $categoryIds, true)) {
            array_unshift($categoryIds, $primary);
        }
        if ($primary === null) {
            $primary = $categoryIds[0] ?? null;
        }

        /** @var array<string, mixed> $baseRule */
        $baseRule = is_array($json['base'] ?? null) ? $json['base'] : ProductModel::blankRule();

        /** @var list<array{size: string, madeToOrder: bool, rule: array<string, mixed>}> $sized */
        $sized = [];
        foreach (($json['variants'] ?? []) as $variant) {
            if (!is_array($variant)) {
                continue;
            }
            $size = (string) ($variant['size'] ?? '');
            if ($size === '') {
                continue;
            }
            $sized[] = [
                'size' => $size,
                'madeToOrder' => !empty($variant['madeToOrder']),
                'rule' => is_array($variant['rule'] ?? null)
                    ? $variant['rule']
                    : ProductModel::blankRule(),
            ];
        }

        $defaultSize = $json['defaultSize'] ?? null;
        $defaultSize = is_string($defaultSize) && $defaultSize !== '' ? $defaultSize : null;
        if ($defaultSize !== null) {
            $ok = false;
            foreach ($sized as $v) {
                if ($v['size'] === $defaultSize) {
                    $ok = true;
                    break;
                }
            }
            if (!$ok) {
                $defaultSize = null;
            }
        }

        /** @var list<array{label: string, value: string}> $specs */
        $specs = [];
        foreach (($json['specs'] ?? []) as $spec) {
            if (!is_array($spec)) {
                continue;
            }
            $specs[] = [
                'label' => (string) ($spec['label'] ?? ''),
                'value' => (string) ($spec['value'] ?? ''),
            ];
        }

        $main = null;
        if (is_array($json['mainImage'] ?? null) && isset($json['mainImage']['imageId'])) {
            $main = [
                'imageId' => (int) $json['mainImage']['imageId'],
                'alt' => (string) ($json['mainImage']['alt'] ?? ''),
            ];
        }

        /** @var list<array{imageId: int, alt: string}> $gallery */
        $gallery = [];
        foreach (($json['gallery'] ?? []) as $item) {
            if (!is_array($item) || !isset($item['imageId'])) {
                continue;
            }
            $gallery[] = [
                'imageId' => (int) $item['imageId'],
                'alt' => (string) ($item['alt'] ?? ''),
            ];
        }

        $now = $this->clock->nowDb();
        $slugForUpdate = (string) ($existing['slug'] ?? '');
        if (
            !$isCreate
            && isset($json['slug'])
            && is_string($json['slug'])
            && $json['slug'] !== ''
        ) {
            $slugForUpdate = $json['slug'];
        }

        $productId = 0;

        $this->db->transaction(function () use (
            $isCreate,
            $id,
            $name,
            $code,
            $info,
            $description,
            $deliveryText,
            $madeToOrder,
            $typeCode,
            $firmnessCode,
            $heightCode,
            $primary,
            $categoryIds,
            $baseRule,
            $sized,
            $defaultSize,
            $specs,
            $main,
            $gallery,
            $adminId,
            $now,
            $slugForUpdate,
            &$productId
        ): void {
            if ($isCreate) {
                $slug = Slugger::unique(
                    Slugger::slugify($name, 120),
                    fn (string $candidate): bool => $this->products->slugExists($candidate),
                    120
                );
                $productId = $this->products->insert([
                    'slug' => $slug,
                    'code' => $code,
                    'name' => $name,
                    'info' => $info,
                    'description' => $description,
                    'primary_category_id' => $primary,
                    'type_code' => $typeCode,
                    'firmness_code' => $firmnessCode,
                    'height_code' => $heightCode,
                    'made_to_order' => $madeToOrder ? 1 : 0,
                    'delivery_text' => $deliveryText,
                    'default_size' => $defaultSize,
                    'sort_order' => $this->products->nextSortOrder(),
                    'search_text' => '',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $productId = (int) $id;
                $this->products->update($productId, [
                    'slug' => $slugForUpdate,
                    'code' => $code,
                    'name' => $name,
                    'info' => $info,
                    'description' => $description,
                    'primary_category_id' => $primary,
                    'type_code' => $typeCode,
                    'firmness_code' => $firmnessCode,
                    'height_code' => $heightCode,
                    'made_to_order' => $madeToOrder ? 1 : 0,
                    'delivery_text' => $deliveryText,
                    'default_size' => $defaultSize,
                    'updated_at' => $now,
                ]);
            }

            $this->products->replaceCategories($productId, $categoryIds);
            $this->products->upsertBaseVariant(
                $productId,
                ProductModel::ruleToColumns($baseRule),
                $madeToOrder
            );
            $this->products->syncSizedVariants($productId, $sized);
            $this->products->replaceSpecs($productId, $specs);
            $this->products->replaceImages($productId, $main, $gallery);
            $this->catalog->reindexSearchText($productId);

            $summary = $isCreate
                ? ('Нов продукт: ' . $name)
                : ('Редактиран продукт: ' . $name);
            $this->audit->record(
                $adminId,
                $isCreate ? 'product_create' : 'product_update',
                'product',
                $productId,
                $summary,
                null
            );
        });

        $row = $this->products->find($productId);
        if ($row === null) {
            throw new NotFoundException('Продуктът не е намерен.');
        }

        $this->cache->purgeAll();

        return [
            'id' => $productId,
            'slug' => (string) $row['slug'],
            'updatedAt' => (string) $row['updated_at'],
        ];
    }

    public function setArchived(int $id, bool $archived, int $adminId): void
    {
        $row = $this->products->find($id);
        if ($row === null) {
            throw new NotFoundException('Продуктът не е намерен.');
        }
        $name = (string) $row['name'];

        $this->db->transaction(function () use ($id, $archived, $adminId, $name): void {
            $this->products->setArchived($id, $archived);
            $this->audit->record(
                $adminId,
                $archived ? 'product_archive' : 'product_restore',
                'product',
                $id,
                ($archived ? 'Архивиран продукт: ' : 'Възстановен продукт: ') . $name,
                null
            );
        });

        $this->cache->purgeAll();
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function toEditorJson(array $row): array
    {
        $id = (int) $row['id'];
        $variantRows = $this->products->variants($id);
        $baseRule = ProductModel::blankRule();
        $sized = [];
        foreach ($variantRows as $variant) {
            $rule = ProductModel::ruleToEditor(PriceRule::fromVariantRow($variant));
            if ($variant['size'] === null) {
                $baseRule = $rule;
            } else {
                $sized[] = [
                    'size' => (string) $variant['size'],
                    'madeToOrder' => (bool) $variant['made_to_order'],
                    'rule' => $rule,
                ];
            }
        }

        $mainImage = null;
        $gallery = [];
        foreach ($this->products->images($id, $this->images) as $img) {
            $slot = [
                'imageId' => $img['imageId'],
                'alt' => $img['alt'],
                'image' => $img['image'],
            ];
            if ($img['role'] === 'main') {
                $mainImage = $slot;
            } else {
                $gallery[] = $slot;
            }
        }

        return [
            'id' => $id,
            'slug' => (string) $row['slug'],
            'updatedAt' => (string) $row['updated_at'],
            'name' => (string) $row['name'],
            'code' => (string) $row['code'],
            'primaryCategoryId' => $row['primary_category_id'] !== null
                ? (int) $row['primary_category_id']
                : null,
            'categoryIds' => $this->products->categoryIds($id),
            'info' => (string) $row['info'],
            'description' => (string) $row['description'],
            'madeToOrder' => (bool) $row['made_to_order'],
            'deliveryText' => (string) $row['delivery_text'],
            'typeCode' => $row['type_code'] !== null ? (string) $row['type_code'] : null,
            'firmnessCode' => $row['firmness_code'] !== null ? (string) $row['firmness_code'] : null,
            'heightCode' => $row['height_code'] !== null ? (string) $row['height_code'] : null,
            'defaultSize' => $row['default_size'] !== null ? (string) $row['default_size'] : null,
            'mainImage' => $mainImage,
            'gallery' => $gallery,
            'base' => $baseRule,
            'variants' => $sized,
            'specs' => $this->products->specs($id),
            'archived' => $row['archived_at'] !== null,
        ];
    }

    private function nullableCode(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        return (string) $value;
    }
}
