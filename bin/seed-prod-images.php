#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

/**
 * Imports images for the production seed (database/prod_seed).
 *
 * - Products: photos from the old site in database/prod_seed/images/<product code>/NN.<ext>;
 *   the first becomes the main image, the rest the gallery.
 * - Categories and home/content images: the old site has none, so the demo images are used.
 *
 * Safe to re-run: anything that already has an image is skipped.
 * Run after: php bin/migrate.php --dir=database/prod_seed
 *
 * Usage: php bin/seed-prod-images.php [--test]
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Clock;
use App\Core\Database;
use App\Models\ImageRepository;
use App\Services\Images\ImageProcessor;
use App\Services\Images\ImageStore;

$useTest = in_array('--test', $argv, true);
$cfgKey = $useTest ? 'db_test' : 'db';
/** @var array<string, mixed> $cfg */
$cfg = config($cfgKey);
if (!is_array($cfg) || trim((string) ($cfg['name'] ?? '')) === '') {
    fwrite(STDERR, "Config {$cfgKey} is not set.\n");
    exit(1);
}

$uploads = config('paths.uploads');
if (!is_string($uploads) || $uploads === '') {
    $uploads = APP_ROOT . '/public/uploads';
}
$tmpDir = rtrim((string) config('paths.storage'), '/') . '/tmp';
if (!is_dir($tmpDir) && !mkdir($tmpDir, 0750, true) && !is_dir($tmpDir)) {
    fwrite(STDERR, "Cannot create {$tmpDir}\n");
    exit(1);
}

$productDir = APP_ROOT . '/database/prod_seed/images';
$demoDir = APP_ROOT . '/demo/assets/images';

/** Category slug => [demo image, alt]. Антре/Дневна/Офис have no demo photo of their own; the closest is used. */
$categoryImages = [
    'mattresses' => ['mattress', 'Бял матрак на легло'],
    'accessories' => ['pillows', 'Възглавници и топ матрак'],
    'beds' => ['bed', 'Тапицирано двойно легло в светла спалня'],
    'bedrooms' => ['bedroom', 'Модерна спалня с дървен интериор'],
    'sofas' => ['sofa', 'Сив ъглов диван в дневна'],
    'dining' => ['dining', 'Трапезна маса със столове в неутрални тонове'],
    'kids' => ['kids', 'Детска стая'],
    'kitchens' => ['kitchen', 'Модерна кухня'],
    'antre' => ['wardrobe', 'Гардероб с плъзгащи врати'],
    'dnevna' => ['sofa', 'Сив ъглов диван в дневна'],
    'ofis' => ['showroom', 'Интериор на мебелен шоурум'],
];
/** Content image key => [demo image, alt] (same as the demo seed). */
$contentImages = [
    'home.hero' => ['hero', 'Светла спалня с уютно двойно легло'],
    'home.banner.0' => ['bedroom', 'Модерна спалня с дървен интериор'],
    'home.banner.1' => ['sofa', 'Сив ъглов диван в дневна'],
    'shared.showroom' => ['showroom', 'Интериор на мебелен шоурум'],
];
$cutouts = ['mattress' => true];

$db = new Database($cfg);
$clock = new Clock();
$processor = new ImageProcessor($tmpDir);
$store = new ImageStore($uploads);
$repo = new ImageRepository($db, $clock);

/** @var array<string, int> $demoIds demo name => image id, so a demo photo is stored once */
$demoIds = [];
$import = static function (string $file, bool $cutout) use ($processor, $store, $repo): int {
    $processed = $processor->process($file);
    return $repo->create($store->store($processed), $processed, $cutout);
};
$demo = static function (string $name) use (&$demoIds, $demoDir, $cutouts, $import): int {
    if (!isset($demoIds[$name])) {
        $file = $demoDir . '/' . $name . '.jpg';
        if (!is_file($file)) {
            throw new RuntimeException("Demo image not found: {$file}");
        }
        $demoIds[$name] = $import($file, isset($cutouts[$name]));
    }
    return $demoIds[$name];
};

$counts = ['products' => 0, 'productImages' => 0, 'categories' => 0, 'content' => 0, 'skipped' => 0];
$now = $clock->nowDb();

try {
    // ---- products
    foreach ($db->all('SELECT id, code, name FROM products ORDER BY sort_order, id') as $p) {
        $has = (int) $db->scalar('SELECT COUNT(*) FROM product_images WHERE product_id = :p', ['p' => $p['id']]);
        if ($has > 0) {
            $counts['skipped']++;
            continue;
        }
        $files = glob($productDir . '/' . $p['code'] . '/*.{jpg,jpeg,png,webp,JPG,JPEG,PNG}', GLOB_BRACE) ?: [];
        sort($files);
        if ($files === []) {
            echo "  no photos for {$p['code']} ({$p['name']}), using demo mattress\n";
            $files = [null];
        }
        foreach ($files as $i => $file) {
            try {
                $imageId = $file === null ? $demo('mattress') : $import($file, false);
            } catch (Throwable $e) {
                echo "  skip {$file}: {$e->getMessage()}\n";
                continue;
            }
            $hasMain = (int) $db->scalar(
                "SELECT COUNT(*) FROM product_images WHERE product_id = :p AND role = 'main'",
                ['p' => $p['id']]
            );
            $db->run(
                'INSERT INTO product_images (product_id, image_id, role, alt, sort_order)
                 VALUES (:p, :i, :role, :alt, :sort)',
                [
                    'p' => $p['id'],
                    'i' => $imageId,
                    'role' => $hasMain === 0 ? 'main' : 'gallery',
                    'alt' => $i === 0 ? (string) $p['name'] : $p['name'] . ' – снимка ' . ($i + 1),
                    'sort' => $hasMain === 0 ? 0 : $i - 1,
                ]
            );
            $counts['productImages']++;
        }
        $counts['products']++;
    }

    // ---- categories
    foreach ($db->all('SELECT id, slug, name FROM categories WHERE image_id IS NULL') as $c) {
        [$name, $alt] = $categoryImages[$c['slug']] ?? [null, ''];
        if ($name === null) {
            echo "  no demo image mapped for category {$c['slug']}\n";
            continue;
        }
        $db->run(
            'UPDATE categories SET image_id = :i, image_alt = :alt, updated_at = :u WHERE id = :id',
            ['i' => $demo($name), 'alt' => $alt, 'u' => $now, 'id' => $c['id']]
        );
        $counts['categories']++;
    }

    // ---- home / shared content images
    foreach ($contentImages as $key => [$name, $alt]) {
        if ($db->scalar('SELECT COUNT(*) FROM content_images WHERE `key` = :k', ['k' => $key]) > 0) {
            continue;
        }
        $db->run(
            'INSERT INTO content_images (`key`, image_id, alt, updated_at, updated_by) VALUES (:k, :i, :alt, :at, NULL)',
            ['k' => $key, 'i' => $demo($name), 'alt' => $alt, 'at' => $now]
        );
        $counts['content']++;
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Image import failed: ' . $e->getMessage() . "\n");
    exit(1);
}

echo sprintf(
    "Images: %d products (%d photos), %d categories, %d content images; %d products already had images.\n",
    $counts['products'],
    $counts['productImages'],
    $counts['categories'],
    $counts['content'],
    $counts['skipped']
);
exit(0);
