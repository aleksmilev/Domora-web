<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$pageId = (string) ($data['pageId'] ?? 'pg-store');
$documentTitle = (string) ($data['documentTitle'] ?? brand_name());
$metaDescription = (string) ($data['metaDescription'] ?? '');
$canonical = $data['canonical'] ?? null;
$robots = $data['robots'] ?? null;
$content = (string) ($data['content'] ?? '');
$editMode = ($data['editMode'] ?? false) === true || is_edit_mode();
$adminTemplate = (string) ($data['adminTemplate'] ?? 'index');
$bodyAttrs = $editMode ? ' class="admin-view" data-template="' . e($adminTemplate) . '"' : '';
?>
<!DOCTYPE html>
<html lang="bg" class="no-js">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php if ($metaDescription !== ''): ?>
<meta name="description" content="<?= e($metaDescription) ?>">
<?php endif; ?>
<meta name="theme-color" content="#1d3557">
<?php if ($editMode): ?>
<meta name="robots" content="noindex,nofollow">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<?php elseif (is_string($robots) && $robots !== ''): ?>
<meta name="robots" content="<?= e($robots) ?>">
<?php endif; ?>
<?php if (is_string($canonical) && $canonical !== ''): ?>
<link rel="canonical" href="<?= e($canonical) ?>">
<?php endif; ?>
<?php foreach (($data['ogTags'] ?? []) as $ogName => $ogValue): ?>
<?php if (str_starts_with((string) $ogName, 'twitter:')): ?>
<meta name="<?= e((string) $ogName) ?>" content="<?= e((string) $ogValue) ?>">
<?php else: ?>
<meta property="<?= e((string) $ogName) ?>" content="<?= e((string) $ogValue) ?>">
<?php endif; ?>
<?php endforeach; ?>
<?php foreach (($data['jsonLd'] ?? []) as $ldBlock): ?>
<script type="application/ld+json"><?= \App\Services\Seo::encode($ldBlock) ?></script>
<?php endforeach; ?>
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<title><?= e($documentTitle) ?></title>
<link rel="stylesheet" href="<?= e(asset('fonts/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/styles.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/orders.css')) ?>">
<?php if ($editMode): ?>
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
<script defer src="<?= e(asset('js/admin/api.js')) ?>"></script>
<script defer src="<?= e(asset('js/admin/ui.js')) ?>"></script>
<script defer src="<?= e(asset('js/admin/images.js')) ?>"></script>
<script defer src="<?= e(asset('js/admin/category-editor.js')) ?>"></script>
<script defer src="<?= e(asset('js/admin/editor.js')) ?>"></script>
<script defer src="<?= e(asset('js/store.js')) ?>"></script>
<?php else: ?>
<script defer src="<?= e(asset('js/cart.js')) ?>"></script>
<script defer src="<?= e(asset('js/checkout.js')) ?>"></script>
<script defer src="<?= e(asset('js/store.js')) ?>"></script>
<?php endif; ?>
</head>
<body<?= $bodyAttrs ?>>
<?php if ($editMode): ?>
<?php require APP_ROOT . '/app/Views/partials/admin-bar.php'; ?>
<?php elseif (($data['adminViewer'] ?? false) === true): ?>
<?php require APP_ROOT . '/app/Views/partials/admin-viewer-bar.php'; ?>
<?php endif; ?>
<a class="skip-link" href="#main-content">Към основното съдържание</a>
<div class="pg on" id="<?= e($pageId) ?>">
<div class="layout-001">
<?php require APP_ROOT . '/app/Views/partials/header.php'; ?>
<?php require APP_ROOT . '/app/Views/partials/nav.php'; ?>
<?= $content ?>
<?php require APP_ROOT . '/app/Views/partials/footer.php'; ?>
</div>
</div>
</body>
</html>
