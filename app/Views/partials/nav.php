<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
/** @var list<array<string, mixed>> $navCategories */
$navCategories = $data['navCategories'] ?? [];
$navActive = $data['navActive'] ?? null;
$navCurrent = ($data['navCurrent'] ?? true) === true;
$ariaCurrent = $navCurrent ? 'page' : 'location';

$linkClass = static function (string $key) use ($navActive): string {
    $base = $key === 'offers' ? 'link-026' : 'link-025';
    if ($navActive === $key) {
        return $base . ' nav-active';
    }
    return $base;
};
?>
<nav class="nav-023 storefront-nav" id="storefront-nav" aria-label="Основна навигация">
<div class="layout-024">
<a class="<?= e($linkClass('home')) ?>" data-category="home" href="<?= e(url('/')) ?>"<?= $navActive === 'home' ? ' aria-current="' . e($ariaCurrent) . '"' : '' ?>>Начало</a>
<a class="<?= e($linkClass('all')) ?>" data-category="all" href="<?= e(url('/categories')) ?>"<?= $navActive === 'all' ? ' aria-current="' . e($ariaCurrent) . '"' : '' ?>>Категории</a>
<?php foreach ($navCategories as $category): ?>
<?php
    $slug = (string) $category['slug'];
    $name = (string) $category['name'];
?>
<a class="<?= e($linkClass($slug)) ?>" data-category="<?= e($slug) ?>" href="<?= e(url(category_path($category))) ?>"<?= $navActive === $slug ? ' aria-current="' . e($ariaCurrent) . '"' : '' ?>><?= e($name) ?></a>
<?php endforeach; ?>
<a class="<?= e($linkClass('offers')) ?>" data-category="offers" href="<?= e(url('/promotions')) ?>"<?= $navActive === 'offers' ? ' aria-current="' . e($ariaCurrent) . '"' : '' ?>>Промоции</a>
</div>
</nav>
