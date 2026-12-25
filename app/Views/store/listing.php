<?php
declare(strict_types=1);

use App\Services\Attributes;
use App\Services\ListingQuery;
use App\Services\ListingResult;

/** @var array<string, mixed> $data */
/** @var ListingResult $result */
$result = $data['result'];
/** @var ListingQuery $query */
$query = $data['query'];
$formAction = (string) ($data['formAction'] ?? url('/categories'));
$categoryId = $data['categoryId'] ?? null;
$filterToggle = $result->filterCount > 0
    ? 'Филтри (' . $result->filterCount . ')'
    : 'Филтри';

$crumbs = [
    ['label' => 'Начало', 'href' => url('/')],
];
if ($query->mode === 'search') {
    $crumbs[] = [
        'label' => $result->crumb !== '' ? $result->crumb : 'Търсене',
        'current' => true,
        'id' => 'category-crumb',
    ];
} else {
    $crumbs[] = ['label' => 'Категории', 'href' => url('/categories')];
    $crumbs[] = [
        'label' => $result->crumb !== '' ? $result->crumb : $result->title,
        'current' => true,
        'id' => 'category-crumb',
    ];
}
?>
<main class="main-099" id="main-content" tabindex="-1"<?= is_edit_mode() && is_int($categoryId) ? ' data-category-id="' . e((string) $categoryId) . '"' : '' ?>>
<?php
$data['crumbs'] = $crumbs;
$data['ld'] = true;
require APP_ROOT . '/app/Views/partials/breadcrumbs.php';
?>
<div class="layout-102"><h1 class="heading-103" id="catalog-title"><?= e($result->title) ?></h1><span class="text-076" id="catalog-count" aria-live="polite"><?= e(plural_products($result->count)) ?></span></div>
<?php if ($result->showFilters): ?>
<button class="mobile-filter-toggle" type="button" aria-controls="catalog-filters" aria-expanded="false"><?= e($filterToggle) ?></button>
<?php endif; ?>
<form id="catalog-form" class="layout-104" method="get" action="<?= e($formAction) ?>">
<?php if ($query->mode === 'search'): ?>
<input type="hidden" name="q" value="<?= e($query->q) ?>">
<?php endif; ?>
<?php if ($query->mode === 'offers' && $query->group !== null): ?>
<input type="hidden" name="group" value="<?= e($query->group) ?>">
<?php endif; ?>
<?php if ($result->showFilters): ?>
<?php require APP_ROOT . '/app/Views/partials/filters.php'; ?>
<?php endif; ?>
<section class="section-118" aria-label="Продукти">
<div class="layout-119">
<span id="catalog-context"><?= e($result->contextText) ?></span>
<div class="layout-113"><label for="srt">Подреди по</label><select class="select-120" id="srt" name="sort">
<?php foreach (Attributes::SORTS as $value => $label): ?>
<option value="<?= e((string) $value) ?>"<?= $query->sort === $value ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
</select><noscript><button type="submit">Подреди</button></noscript></div>
</div>
<div id="active-filters" class="active-filters"<?= $result->chips === [] ? ' hidden' : '' ?> aria-label="Приложени филтри">
<?php foreach ($result->chips as $chip): ?>
<a class="filter-chip" href="<?= e((string) $chip['removeUrl']) ?>" aria-label="<?= e('Премахни филтъра: ' . $chip['label']) ?>"><?= e((string) $chip['label']) ?> ×</a>
<?php endforeach; ?>
<?php if ($result->chips !== []): ?>
<a class="clear-filters-link" href="<?= e($result->clearAllUrl) ?>">Изчисти всички</a>
<?php endif; ?>
</div>
<div class="layout-121" id="catalog-grid" aria-busy="false">
<?php if ($result->items !== []): ?>
<?php foreach ($result->items as $i => $item): ?>
<?php
$data = [
    'product' => $item['product'],
    'offer' => $item['offer'],
    'eager' => $i < 3,
    'headingTag' => 'h2',
];
require APP_ROOT . '/app/Views/partials/product-card.php';
?>
<?php endforeach; ?>
<?php elseif ($result->emptyState !== null): ?>
<?php $empty = $result->emptyState; ?>
<div class="catalog-empty">
<h2><?= e((string) $empty['heading']) ?></h2>
<p><?= e((string) $empty['text']) ?></p>
<div class="empty-actions">
<?php if (!empty($empty['showClear'])): ?>
<a class="button-116" href="<?= e($result->clearAllUrl) ?>">Изчисти филтрите</a>
<?php endif; ?>
<?php foreach ($empty['suggestions'] ?? [] as $term): ?>
<a class="link-072" href="<?= e(url('/search', ['q' => (string) $term])) ?>">Потърси „<?= e((string) $term) ?>“</a>
<?php endforeach; ?>
<a class="link-084" href="<?= e(url('/categories')) ?>">Всички категории</a>
</div>
<?php if (!empty($empty['hint'])): ?>
<p class="empty-hint"><?= e((string) $empty['hint']) ?></p>
<?php endif; ?>
</div>
<?php endif; ?>
</div>
<?php require APP_ROOT . '/app/Views/partials/pagination.php'; ?>
</section>
</form>
</main>
