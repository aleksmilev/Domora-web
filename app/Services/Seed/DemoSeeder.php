<?php
declare(strict_types=1);

namespace App\Services\Seed;

use App\Core\Clock;
use App\Core\Database;
use RuntimeException;

final class DemoSeeder
{
    /** @var array<string, mixed> */
    private array $catalog;

    /** @var array<string, mixed> */
    private array $extras;

    public function __construct(
        private Database $db,
        private Clock $clock,
        private SeedImages $images,
        private string $uploadsDir,
        string $catalogPath,
        string $extrasPath,
    ) {
        $raw = file_get_contents($catalogPath);
        if ($raw === false) {
            throw new RuntimeException('Cannot read catalog: ' . $catalogPath);
        }
        /** @var array<string, mixed> $catalog */
        $catalog = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $this->catalog = $catalog;

        /** @var array<string, mixed> $extras */
        $extras = require $extrasPath;
        $this->extras = $extras;
    }

    /**
     * @return array{categories: int, products: int, variants: int, images: int}
     */
    public function run(bool $fresh): array
    {
        if (!$fresh) {
            $count = (int) $this->db->scalar('SELECT COUNT(*) FROM products');
            if ($count > 0) {
                throw new RuntimeException('Database is not empty. Use --fresh.');
            }
        }

        if ($fresh) {
            $this->wipeData();
            $this->clearUploadFiles();
        }

        // Kept for API compatibility with older SeedImages callers.
        $this->images->setStagingSubdir('seed.tmp');

        /** @var array{categories: int, products: int, variants: int, images: int} $counts */
        $counts = $this->db->transaction(function (): array {
            return $this->seedAll();
        });

        return $counts;
    }

    /**
     * @return array{categories: int, products: int, variants: int, images: int}
     */
    private function seedAll(): array
    {
        $now = $this->clock->nowDb();
        /** @var array<string, bool> $cutouts */
        $cutouts = array_fill_keys($this->extras['cutout_images'] ?? [], true);

        $needed = $this->collectImageNames();
        /** @var array<string, int> $imageIds */
        $imageIds = [];
        foreach ($needed as $name) {
            $imageIds[$name] = $this->images->import($name, isset($cutouts[$name]));
        }

        /** @var array<string, string> $categories */
        $categories = $this->catalog['categories'] ?? [];
        /** @var array<string, string> $categoryImages */
        $categoryImages = $this->catalog['categoryImages'] ?? [];
        /** @var array<string, string> $categoryDescriptions */
        $categoryDescriptions = $this->catalog['categoryDescriptions'] ?? [];
        /** @var array<string, string> $categoryAlts */
        $categoryAlts = $this->extras['category_alts'] ?? [];

        /** @var array<string, int> $categoryIds */
        $categoryIds = [];
        $catIndex = 0;
        foreach ($categories as $slug => $name) {
            $imageName = $categoryImages[$slug] ?? null;
            $imageId = $imageName !== null ? ($imageIds[$imageName] ?? null) : null;
            $categoryIds[$slug] = $this->db->insert(
                'INSERT INTO categories (
                    slug, name, description, image_id, image_alt, sort_order, created_at, updated_at
                 ) VALUES (
                    :slug, :name, :desc, :image_id, :alt, :sort, :c, :u
                 )',
                [
                    'slug' => $slug,
                    'name' => $name,
                    'desc' => $categoryDescriptions[$slug] ?? '',
                    'image_id' => $imageId,
                    'alt' => $categoryAlts[$slug] ?? '',
                    'sort' => $catIndex * 10,
                    'c' => $now,
                    'u' => $now,
                ]
            );
            $catIndex++;
        }

        /** @var list<array<string, mixed>> $products */
        $products = $this->catalog['products'] ?? [];
        /** @var array<string, int> $productIds */
        $productIds = [];
        $variantCount = 0;

        foreach ($products as $index => $product) {
            $slug = (string) $product['id'];
            $madeToOrder = !empty($product['order']);
            $categorySlug = (string) $product['category'];
            $primaryCategoryId = $categoryIds[$categorySlug] ?? null;
            /** @var array<string, string> $defaultSizes */
            $defaultSizes = $this->extras['default_sizes'] ?? [];

            $productId = $this->db->insert(
                'INSERT INTO products (
                    slug, code, name, info, description, primary_category_id,
                    type_code, firmness_code, height_code, made_to_order, delivery_text,
                    default_size, sort_order, search_text, created_at, updated_at
                 ) VALUES (
                    :slug, :code, :name, :info, :desc, :cat,
                    :type, :firmness, :height, :mto, :delivery,
                    :default_size, :sort, \'\', :c, :u
                 )',
                [
                    'slug' => $slug,
                    'code' => (string) $product['code'],
                    'name' => (string) $product['name'],
                    'info' => (string) ($product['info'] ?? ''),
                    'desc' => (string) ($product['description'] ?? ''),
                    'cat' => $primaryCategoryId,
                    'type' => $product['type'] ?? null,
                    'firmness' => $product['firmness'] ?? null,
                    'height' => $product['height'] ?? null,
                    'mto' => $madeToOrder ? 1 : 0,
                    'delivery' => $madeToOrder ? "10\u{2013}15 дни" : "2\u{2013}5 работни дни",
                    'default_size' => $defaultSizes[$slug] ?? null,
                    'sort' => $index * 10,
                    'c' => $now,
                    'u' => $now,
                ]
            );
            $productIds[$slug] = $productId;

            if ($primaryCategoryId !== null) {
                $this->db->run(
                    'INSERT INTO product_categories (product_id, category_id) VALUES (:p, :c)',
                    ['p' => $productId, 'c' => $primaryCategoryId]
                );
            }

            $sort = 0;
            foreach (DemoPrices::variantsFor($product) as $variant) {
                $this->db->run(
                    'INSERT INTO product_variants (
                        product_id, size, regular_price_cents, discount_kind, discount_value,
                        discount_display, discount_start, discount_end, made_to_order, sort_order
                     ) VALUES (
                        :p, :size, :regular, :kind, :value, :display, NULL, NULL, :mto, :sort
                     )',
                    [
                        'p' => $productId,
                        'size' => $variant['size'],
                        'regular' => $variant['regularCents'],
                        'kind' => $variant['discountKind'],
                        'value' => $variant['discountValue'],
                        'display' => 'percent',
                        'mto' => $variant['madeToOrder'] ? 1 : 0,
                        'sort' => $sort,
                    ]
                );
                $variantCount++;
                $sort++;
            }

            $specIndex = 0;
            /** @var array<string, string> $specs */
            $specs = is_array($product['specs'] ?? null) ? $product['specs'] : [];
            foreach ($specs as $label => $value) {
                $this->db->run(
                    'INSERT INTO product_specs (product_id, label, value, sort_order)
                     VALUES (:p, :label, :value, :sort)',
                    [
                        'p' => $productId,
                        'label' => $label,
                        'value' => $value,
                        'sort' => $specIndex,
                    ]
                );
                $specIndex++;
            }

            $mainImage = (string) $product['image'];
            $this->db->run(
                'INSERT INTO product_images (product_id, image_id, role, alt, sort_order)
                 VALUES (:p, :i, \'main\', :alt, 0)',
                [
                    'p' => $productId,
                    'i' => $imageIds[$mainImage],
                    'alt' => 'Илюстрация: ' . $product['name'],
                ]
            );

            if ($slug === 'pocket') {
                /** @var list<array{0: string, 1: string}> $gallery */
                $gallery = $this->extras['pocket_gallery'] ?? [];
                foreach ($gallery as $gIndex => [$gName, $gAlt]) {
                    $this->db->run(
                        'INSERT INTO product_images (product_id, image_id, role, alt, sort_order)
                         VALUES (:p, :i, \'gallery\', :alt, :sort)',
                        [
                            'p' => $productId,
                            'i' => $imageIds[$gName],
                            'alt' => $gAlt,
                            'sort' => $gIndex,
                        ]
                    );
                }
            }
        }

        /** @var array{sections: list<string>, hidden: list<string>, featured: list<string>, popular: list<string>} $home */
        $home = $this->extras['home'];
        $this->putSetting('home.sections', $home['sections'], $now);
        $this->putSetting('home.hidden', $home['hidden'], $now);
        $this->putSetting(
            'home.featured',
            array_map(static fn (string $s): int => $productIds[$s], $home['featured']),
            $now
        );
        $this->putSetting(
            'home.popular',
            array_map(static fn (string $s): int => $productIds[$s], $home['popular']),
            $now
        );

        /** @var array<string, array{0: string, 1: string}> $contentImages */
        $contentImages = $this->extras['content_images'] ?? [];
        foreach ($contentImages as $key => [$imageName, $alt]) {
            $this->db->run(
                'INSERT INTO content_images (`key`, image_id, alt, updated_at, updated_by)
                 VALUES (:k, :i, :alt, :at, NULL)',
                [
                    'k' => $key,
                    'i' => $imageIds[$imageName],
                    'alt' => $alt,
                    'at' => $now,
                ]
            );
        }

        return [
            'categories' => count($categoryIds),
            'products' => count($productIds),
            'variants' => $variantCount,
            'images' => count($imageIds),
        ];
    }

    /** @param list<mixed> $value */
    private function putSetting(string $key, array $value, string $now): void
    {
        $this->db->run(
            'INSERT INTO settings (`key`, value, updated_at) VALUES (:k, :v, :at)',
            [
                'k' => $key,
                'v' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'at' => $now,
            ]
        );
    }

    private function wipeData(): void
    {
        $tables = [
            'order_items',
            'order_events',
            'orders',
            'product_images',
            'product_specs',
            'product_variants',
            'product_categories',
            'products',
            'content_images',
            'content_blocks',
            'categories',
            'settings',
            'images',
        ];
        foreach ($tables as $table) {
            $this->db->run('DELETE FROM `' . $table . '`');
        }
    }

    /** @return list<string> */
    private function collectImageNames(): array
    {
        $names = [];

        /** @var list<array<string, mixed>> $products */
        $products = $this->catalog['products'] ?? [];
        foreach ($products as $product) {
            $names[(string) $product['image']] = true;
        }

        /** @var array<string, string> $categoryImages */
        $categoryImages = $this->catalog['categoryImages'] ?? [];
        foreach ($categoryImages as $name) {
            $names[$name] = true;
        }

        /** @var list<array{0: string, 1: string}> $gallery */
        $gallery = $this->extras['pocket_gallery'] ?? [];
        foreach ($gallery as [$name]) {
            $names[$name] = true;
        }

        /** @var array<string, array{0: string, 1: string}> $contentImages */
        $contentImages = $this->extras['content_images'] ?? [];
        foreach ($contentImages as [$name]) {
            $names[$name] = true;
        }

        $list = array_keys($names);
        sort($list);
        return $list;
    }

    /**
     * Removes hashed upload trees and legacy seed folders; keeps `.htaccess`.
     */
    private function clearUploadFiles(): void
    {
        if (!is_dir($this->uploadsDir)) {
            return;
        }
        foreach (scandir($this->uploadsDir) ?: [] as $item) {
            if ($item === '.' || $item === '..' || $item === '.htaccess') {
                continue;
            }
            $path = $this->uploadsDir . '/' . $item;
            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                @unlink($path);
            }
        }
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
