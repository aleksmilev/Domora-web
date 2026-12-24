<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$message = (string) ($data['message'] ?? 'Страницата не е намерена.');
?>
<!DOCTYPE html>
<html lang="bg">
<head>
    <meta charset="utf-8">
    <title>404</title>
</head>
<body>
    <h1>404</h1>
    <p><?= htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8') ?></p>
</body>
</html>
