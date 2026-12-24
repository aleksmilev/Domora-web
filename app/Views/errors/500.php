<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$message = (string) ($data['message'] ?? 'Възникна грешка. Опитайте отново.');
$debug = !empty($data['debug']);
$exceptionClass = (string) ($data['exceptionClass'] ?? '');
$exceptionMessage = (string) ($data['exceptionMessage'] ?? '');
$exceptionLocation = (string) ($data['exceptionLocation'] ?? '');
?>
<!DOCTYPE html>
<html lang="bg">
<head>
    <meta charset="utf-8">
    <title>Грешка</title>
</head>
<body>
    <h1>Грешка</h1>
    <p><?= htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8') ?></p>
<?php if ($debug): ?>
    <pre><?= htmlspecialchars(
        trim($exceptionClass . "\n" . $exceptionMessage . "\n" . $exceptionLocation),
        ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5,
        'UTF-8'
    ) ?></pre>
<?php endif; ?>
</body>
</html>
