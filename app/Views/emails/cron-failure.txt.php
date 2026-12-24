<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$job = (string) ($data['job'] ?? '');
$sofiaTime = (string) ($data['sofiaTime'] ?? '');
$class = (string) ($data['class'] ?? '');
$message = (string) ($data['message'] ?? '');
echo "Планираната задача „{$job}“ приключи с грешка.\n";
echo "\n";
echo "Час (Europe/Sofia): {$sofiaTime}\n";
echo "Грешка: {$class}\n";
echo "Съобщение: {$message}\n";
