<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
/** @var list<array{category: array<string, mixed>, count: int}> $cards */
$cards = $data['cards'] ?? [];
$heading = t_raw('categories.heading');
?>
<main class="main-099 content-page" id="main-content" tabindex="-1">
<?php
$data = [
    'crumbs' => [
        ['label' => 'Начало', 'href' => url('/')],
        ['label' => $heading, 'current' => true],
    ],
];
require APP_ROOT . '/app/Views/partials/breadcrumbs.php';
?>
<div class="layout-102"<?= edit_attr('categories.heading') ?>><h1 class="heading-103"><?= t('categories.heading') ?></h1></div>
<div class="category-directory" id="category-directory">
<?php foreach ($cards as $card): ?>
<?php
    $category = $card['category'];
    $count = (int) $card['count'];
    $slug = (string) $category['slug'];
    $name = (string) $category['name'];
    $description = (string) ($category['description'] ?? '');
    $image = $category['image'] ?? null;
    $alt = (string) ($category['imageAlt'] ?? '');
    if ($alt === '') {
        $alt = $name;
    }
    $isCutout = is_array($image) && (($image['isCutout'] ?? false) === true);
    $slotClass = 'layout-051 photo-slot' . ($isCutout ? ' isolated-photo' : '');
?>
<a class="link-050 directory-card" href="<?= e(url(category_path($category))) ?>"><div class="<?= e($slotClass) ?>">
<?php
$data = [
    'image' => is_array($image) ? $image : null,
    'alt' => $alt,
    'variant' => 'card',
    'eager' => false,
    'class' => '',
];
require APP_ROOT . '/app/Views/partials/picture.php';
?>
</div><div class="directory-label"><span><?= e($name) ?></span><p><?= e($description) ?></p><small><?= e(plural_products($count)) ?></small></div></a>
<?php endforeach; ?>
</div>
</main>
