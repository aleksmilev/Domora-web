<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$title = (string) ($data['title'] ?? brand_name());
?>
<!doctype html>
<html lang="bg">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($title) ?> – <?= e(brand_name()) ?></title>
<link rel="icon" href="/favicon.svg">
<link rel="stylesheet" href="<?= e(asset('fonts/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body class="admin-portal">
<?= $data['content'] ?? '' ?>
<script src="<?= e(asset('js/admin/portal.js')) ?>" defer></script>
</body>
</html>
