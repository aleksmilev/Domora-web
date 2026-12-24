<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
/** @var list<array{label: string, href?: string, current?: bool}> $crumbs */
$crumbs = $data['crumbs'] ?? [];
$aria = (string) ($data['ariaLabel'] ?? 'Път до страницата');
$class = (string) ($data['navClass'] ?? 'nav-100');
?>
<nav class="<?= e($class) ?>" aria-label="<?= e($aria) ?>">
<?php foreach ($crumbs as $i => $crumb): ?>
<?php if ($i > 0): ?><span aria-hidden="true">›</span><?php endif; ?>
<?php if (!empty($crumb['current'])): ?>
<span class="text-101" aria-current="page"<?= !empty($crumb['id']) ? ' id="' . e((string) $crumb['id']) . '"' : '' ?>><?= e((string) $crumb['label']) ?></span>
<?php elseif (!empty($crumb['href'])): ?>
<a class="link-006" href="<?= e((string) $crumb['href']) ?>"><?= e((string) $crumb['label']) ?></a>
<?php else: ?>
<span><?= e((string) $crumb['label']) ?></span>
<?php endif; ?>
<?php endforeach; ?>
</nav>
<?php if (($data['ld'] ?? false) === true && !is_edit_mode()): ?>
<?php
$ldItems = [];
foreach ($crumbs as $crumb) {
    $ldItems[] = [
        'name' => (string) $crumb['label'],
        'url' => !empty($crumb['href']) && empty($crumb['current']) ? seo()->absolute((string) $crumb['href']) : null,
    ];
}
?>
<script type="application/ld+json"><?= \App\Services\Seo::encode(seo()->breadcrumbs($ldItems)) ?></script>
<?php endif; ?>
