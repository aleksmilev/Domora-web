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
     * @return array{id: int, publicId: int, slug: string, updatedAt: string}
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

        $clean = $this->validate($json, $id, $existing);

        $now = $this->clock->nowDb();
        $productId = 0;

        $this->db->transaction(function () use (
            $isCreate,
            $id,
            $clean,
            $adminId,
            $now,
            &$productId
        ): void {
            $name = $clean['name'];
            if ($isCreate) {
                $slug = Slugger::unique(
                    Slugger::slugify($name, 120),
                    fn (string $candidate): bool => $this->products->slugExists($candidate),
                    120
                );
                $productId = $this->products->insert([
                    'slug' => $slug,
                    'code' => $clean['code'],
                    'name' => $name,
                    'info' => $clean['info'],
                    'description' => $clean['description'],
                    'primary_category_id' => $clean['primaryCategoryId'],
                    'type_code' => $clean['typeCode'],
                    'firmness_code' => $clean['firmnessCode'],
                    'height_code' => $clean['heightCode'],
                    'made_to_order' => $clean['madeToOrder'] ? 1 : 0,
                    'delivery_text' => $clean['deliveryText'],
                    'default_size' => $clean['defaultSize'],
                    'sort_order' => $this->products->nextSortOrder(),
                    'search_text' => '',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $productId = (int) $id;
                $this->products->update($productId, [
                    'slug' => $clean['slug'],
                    'code' => $clean['code'],
                    'name' => $name,
                    'info' => $clean['info'],
                    'description' => $clean['description'],
                    'primary_category_id' => $clean['primaryCategoryId'],
                    'type_code' => $clean['typeCode'],
                    'firmness_code' => $clean['firmnessCode'],
                    'height_code' => $clean['heightCode'],
                    'made_to_order' => $clean['madeToOrder'] ? 1 : 0,
                    'delivery_text' => $clean['deliveryText'],
                    'default_size' => $clean['defaultSize'],
                    'updated_at' => $now,
                ]);
            }

            $this->products->replaceCategories($productId, $clean['categoryIds']);
            $this->products->upsertBaseVariant(
                $productId,
                ProductModel::ruleToColumns($clean['base']),
                $clean['madeToOrder']
            );
            $this->products->syncSizedVariants($productId, $clean['variants']);
            $this->products->replaceSpecs($productId, $clean['specs']);
            $this->products->replaceImages($productId, $clean['mainImage'], $clean['gallery']);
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
            'publicId' => (int) $row['public_id'],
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
     * @return list<array{id: int, name: string, archived: bool}>
     */
    public function categoryOptions(): array
    {
        return $this->products->categoryOptions();
    }

    /**
     * @param array<string, mixed> $json
     * @param array<string, mixed>|null $existing
     * @return array{
     *   name: string,
     *   code: string,
     *   slug: string,
     *   info: string,
     *   description: string,
     *   deliveryText: string,
     *   madeToOrder: bool,
     *   typeCode: ?string,
     *   firmnessCode: ?string,
     *   heightCode: ?string,
     *   primaryCategoryId: ?int,
     *   categoryIds: list<int>,
     *   base: array<string, mixed>,
     *   variants: list<array{size: string, madeToOrder: bool, rule: array<string, mixed>}>,
     *   defaultSize: ?string,
     *   specs: list<array{label: string, value: string}>,
     *   mainImage: ?array{imageId: int, alt: string},
     *   gallery: list<array{imageId: int, alt: string}>
     * }
     */
    private function validate(array $json, ?int $id, ?array $existing): array
    {
        $name = Validator::text($json['name'] ?? null, 'Име', 220, 'name');
        $code = Validator::text($json['code'] ?? null, 'Код', 80, 'code');
        if ($this->products->codeExists($code, $id)) {
            throw new ValidationException('Този продуктов код вече се използва.', 'code');
        }

        $slug = '';
        if ($id !== null) {
            $slug = (string) ($existing['slug'] ?? '');
            if (isset($json['slug']) && is_string($json['slug']) && $json['slug'] !== '') {
                $slug = Validator::slug($json['slug'], 'URL адрес', 120);
                if ($this->products->slugExists($slug, $id)) {
                    throw new ValidationException('Този URL адрес вече се използва.', 'slug');
                }
            }
        }

        $info = Validator::text($json['info'] ?? null, 'Кратко описание', 500, 'info');
        $description = Validator::text($json['description'] ?? null, 'Описание', 12000, 'description');
        $deliveryText = Validator::text(
            $json['deliveryText'] ?? null,
            'Срок на доставка',
            100,
            'deliveryText'
        );

        $typeCode = $this->optionalAttr($json['typeCode'] ?? null, Attributes::TYPES, 'typeCode');
        $firmnessCode = $this->optionalAttr(
            $json['firmnessCode'] ?? null,
            Attributes::FIRMNESS,
            'firmnessCode'
        );
        $heightCode = $this->optionalAttr($json['heightCode'] ?? null, Attributes::HEIGHTS, 'heightCode');

        /** @var list<int> $categoryIds */
        $categoryIds = [];
        $rawCategories = $json['categoryIds'] ?? [];
        if (!is_array($rawCategories)) {
            throw new ValidationException('Невалидни данни.', 'categoryIds');
        }
        foreach ($rawCategories as $i => $cid) {
            if (!is_int($cid) && !(is_string($cid) && ctype_digit($cid))) {
                throw new ValidationException('Невалидни данни.', 'categoryIds.' . $i);
            }
            $categoryIds[] = (int) $cid;
        }
        $categoryIds = array_values(array_unique($categoryIds));

        $primary = null;
        if (array_key_exists('primaryCategoryId', $json) && $json['primaryCategoryId'] !== null) {
            if (
                !is_int($json['primaryCategoryId'])
                && !(is_string($json['primaryCategoryId']) && ctype_digit((string) $json['primaryCategoryId']))
            ) {
                throw new ValidationException('Невалидни данни.', 'primaryCategoryId');
            }
            $primary = (int) $json['primaryCategoryId'];
        }
        if ($primary !== null && !in_array($primary, $categoryIds, true)) {
            array_unshift($categoryIds, $primary);
        }
        if ($primary === null) {
            $primary = $categoryIds[0] ?? null;
        }
        foreach ($categoryIds as $i => $cid) {
            if (!$this->products->categoryExists($cid)) {
                throw new ValidationException('Невалидни данни.', 'categoryIds.' . $i);
            }
        }

        if (!is_array($json['base'] ?? null)) {
            throw new ValidationException('Невалидни данни.', 'base');
        }
        $base = $this->validateRule($json['base'], 'base');

        $rawVariants = $json['variants'] ?? [];
        if (!is_array($rawVariants)) {
            throw new ValidationException('Невалидни данни.', 'variants');
        }
        if (count($rawVariants) > 30) {
            throw new ValidationException('Невалидни данни.', 'variants');
        }

        /** @var list<array{size: string, madeToOrder: bool, rule: array<string, mixed>}> $variants */
        $variants = [];
        /** @var array<string, true> $seenSizes */
        $seenSizes = [];
        foreach ($rawVariants as $i => $variant) {
            if (!is_array($variant)) {
                throw new ValidationException('Невалидни данни.', 'variants.' . $i);
            }
            $fieldSize = 'variants.' . $i . '.size';
            try {
                $size = Validator::size($variant['size'] ?? null);
            } catch (ValidationException $e) {
                throw new ValidationException($e->getMessage(), $fieldSize);
            }
            if (isset($seenSizes[$size])) {
                throw new ValidationException('Размерите трябва да са уникални.', $fieldSize);
            }
            $seenSizes[$size] = true;

            if (!is_array($variant['rule'] ?? null)) {
                throw new ValidationException('Невалидни данни.', 'variants.' . $i . '.rule');
            }
            $variants[] = [
                'size' => $size,
                'madeToOrder' => !empty($variant['madeToOrder']),
                'rule' => $this->validateRule($variant['rule'], 'variants.' . $i . '.rule'),
            ];
        }

        $defaultSize = $json['defaultSize'] ?? null;
        $defaultSize = is_string($defaultSize) && $defaultSize !== '' ? $defaultSize : null;
        if ($defaultSize !== null && !isset($seenSizes[$defaultSize])) {
            $defaultSize = null;
        }

        $rawSpecs = $json['specs'] ?? [];
        if (!is_array($rawSpecs)) {
            throw new ValidationException('Невалидни данни.', 'specs');
        }
        if (count($rawSpecs) > 60) {
            throw new ValidationException('Невалидни данни.', 'specs');
        }
        /** @var list<array{label: string, value: string}> $specs */
        $specs = [];
        /** @var array<string, true> $seenLabels */
        $seenLabels = [];
        foreach ($rawSpecs as $i => $spec) {
            if (!is_array($spec)) {
                throw new ValidationException('Невалидни данни.', 'specs.' . $i);
            }
            $label = Validator::text(
                $spec['label'] ?? null,
                'Характеристика',
                100,
                'specs.' . $i . '.label'
            );
            $value = Validator::text(
                $spec['value'] ?? null,
                'Стойност',
                400,
                'specs.' . $i . '.value'
            );
            $labelKey = mb_strtolower($label, 'UTF-8');
            if (isset($seenLabels[$labelKey])) {
                throw new ValidationException(
                    'Характеристиките трябва да имат уникални имена.',
                    'specs.' . $i . '.label'
                );
            }
            $seenLabels[$labelKey] = true;
            $specs[] = ['label' => $label, 'value' => $value];
        }

        $main = null;
        if (array_key_exists('mainImage', $json) && $json['mainImage'] !== null) {
            if (!is_array($json['mainImage'])) {
                throw new ValidationException('Невалидни данни.', 'mainImage');
            }
            $main = $this->validateImageSlot($json['mainImage'], 'mainImage');
        }

        $rawGallery = $json['gallery'] ?? [];
        if (!is_array($rawGallery)) {
            throw new ValidationException('Невалидни данни.', 'gallery');
        }
        if (count($rawGallery) > 12) {
            throw new ValidationException('Невалидни данни.', 'gallery');
        }
        /** @var list<array{imageId: int, alt: string}> $gallery */
        $gallery = [];
        foreach ($rawGallery as $i => $item) {
            if (!is_array($item)) {
                throw new ValidationException('Невалидни данни.', 'gallery.' . $i);
            }
            $gallery[] = $this->validateImageSlot($item, 'gallery.' . $i);
        }

        return [
            'name' => $name,
            'code' => $code,
            'slug' => $slug,
            'info' => $info,
            'description' => $description,
            'deliveryText' => $deliveryText,
            'madeToOrder' => !empty($json['madeToOrder']),
            'typeCode' => $typeCode,
            'firmnessCode' => $firmnessCode,
            'heightCode' => $heightCode,
            'primaryCategoryId' => $primary,
            'categoryIds' => $categoryIds,
            'base' => $base,
            'variants' => $variants,
            'defaultSize' => $defaultSize,
            'specs' => $specs,
            'mainImage' => $main,
            'gallery' => $gallery,
        ];
    }

    /**
     * @param array<string, mixed> $rule
     * @return array<string, mixed>
     */
    private function validateRule(array $rule, string $prefix): array
    {
        $regular = $rule['regularCents'] ?? null;
        if (is_string($regular) && ctype_digit($regular)) {
            $regular = (int) $regular;
        }
        $regularCents = Validator::nonNegativeCents($regular, 'Редовна цена', $prefix . '.regularCents');

        $discount = !empty($rule['discount']);
        $kind = ($rule['kind'] ?? 'percent') === 'amount' ? 'amount' : 'percent';
        $display = ($rule['display'] ?? 'percent') === 'amount' ? 'amount' : 'percent';
        $value = 0;
        $start = null;
        $end = null;

        if ($discount) {
            $rawValue = $rule['value'] ?? null;
            if (is_string($rawValue) && ctype_digit($rawValue)) {
                $rawValue = (int) $rawValue;
            }
            if (!is_int($rawValue) || $rawValue < 0) {
                throw new ValidationException(
                    'Въведете валидна неотрицателна стойност за „Стойност на намалението“.',
                    $prefix . '.value'
                );
            }
            $value = $rawValue;
            // A discount may not bring the price to 0: free items cannot be ordered.
            if ($kind === 'percent' && $value >= 10000) {
                throw new ValidationException(
                    'Намалението трябва да е по-малко от 100%.',
                    $prefix . '.value'
                );
            }
            if ($kind === 'amount' && $regularCents > 0 && $value >= $regularCents) {
                throw new ValidationException(
                    'Намалението трябва да е по-малко от редовната цена.',
                    $prefix . '.value'
                );
            }

            $start = Validator::date($rule['start'] ?? null, $prefix . '.start', false);
            $end = Validator::date($rule['end'] ?? null, $prefix . '.end', false);
            if ($start !== null && $end !== null && $start > $end) {
                throw new ValidationException(
                    'Крайната дата трябва да е след или равна на началната.',
                    $prefix . '.end'
                );
            }
        }

        return [
            'regularCents' => $regularCents,
            'discount' => $discount,
            'kind' => $kind,
            'value' => $value,
            'display' => $display,
            'start' => $start,
            'end' => $end,
        ];
    }

    /**
     * @param array<string, mixed> $slot
     * @return array{imageId: int, alt: string}
     */
    private function validateImageSlot(array $slot, string $prefix): array
    {
        $rawId = $slot['imageId'] ?? null;
        if (is_string($rawId) && ctype_digit($rawId)) {
            $rawId = (int) $rawId;
        }
        if (!is_int($rawId) || $rawId < 1) {
            throw new ValidationException('Невалидни данни.', $prefix . '.imageId');
        }
        if ($this->images->find($rawId) === null) {
            throw new ValidationException('Невалидни данни.', $prefix . '.imageId');
        }
        $alt = Validator::text(
            $slot['alt'] ?? '',
            'Алтернативен текст',
            250,
            $prefix . '.alt',
            false
        );
        return ['imageId' => $rawId, 'alt' => $alt];
    }

    /**
     * @param array<string, string> $allowed
     */
    private function optionalAttr(mixed $value, array $allowed, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || !isset($allowed[$value])) {
            throw new ValidationException('Невалидна стойност.', $field);
        }
        return $value;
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
}
