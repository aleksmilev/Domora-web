<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$documentTitle = (string) ($data['documentTitle'] ?? 'Админ · Управление на сайта – ' . brand_name());
$adminTemplate = (string) ($data['adminTemplate'] ?? 'manage');
$content = (string) ($data['content'] ?? '');
?>
<!DOCTYPE html>
<html lang="bg">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#1d3557">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<title><?= e($documentTitle) ?></title>
<link rel="stylesheet" href="<?= e(asset('fonts/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/styles.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
<script defer src="<?= e(asset('js/admin/api.js')) ?>"></script>
<script defer src="<?= e(asset('js/admin/ui.js')) ?>"></script>
<script defer src="<?= e(asset('js/admin/images.js')) ?>"></script>
<script defer src="<?= e(asset('js/admin/product-editor.js')) ?>"></script>
<script defer src="<?= e(asset('js/admin/category-editor.js')) ?>"></script>
<script defer src="<?= e(asset('js/admin/orders.js')) ?>"></script>
<script defer src="<?= e(asset('js/admin/manage.js')) ?>"></script>
</head>
<body class="admin-view" data-template="<?= e($adminTemplate) ?>">
<?php require APP_ROOT . '/app/Views/partials/admin-bar.php'; ?>
<a class="skip-link" href="#main-content">Към основното съдържание</a>
<?= $content ?>
</body>
</html>
