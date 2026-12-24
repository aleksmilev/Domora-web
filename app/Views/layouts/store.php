<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$pageId = (string) ($data['pageId'] ?? 'pg-store');
$documentTitle = (string) ($data['documentTitle'] ?? 'Домора');
$metaDescription = (string) ($data['metaDescription'] ?? '');
$canonical = $data['canonical'] ?? null;
$robots = $data['robots'] ?? null;
$content = (string) ($data['content'] ?? '');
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
<?php if (is_string($robots) && $robots !== ''): ?>
<meta name="robots" content="<?= e($robots) ?>">
<?php endif; ?>
<?php if (is_string($canonical) && $canonical !== ''): ?>
<link rel="canonical" href="<?= e($canonical) ?>">
<?php endif; ?>
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<title><?= e($documentTitle) ?></title>
<link rel="stylesheet" href="<?= e(asset('fonts/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/styles.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/orders.css')) ?>">
<script defer src="<?= e(asset('js/cart.js')) ?>"></script>
<script defer src="<?= e(asset('js/checkout.js')) ?>"></script>
<script defer src="<?= e(asset('js/store.js')) ?>"></script>
</head>
<body>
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
