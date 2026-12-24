<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$when = (string) ($data['when'] ?? '');
$ip = (string) ($data['ip'] ?? '');
echo "Регистриран е нов вход в администрацията на Домора.\n";
echo "\n";
echo 'Дата и час (Европа/София): ' . $when . "\n";
echo 'IP адрес: ' . $ip . "\n";
echo "\n";
echo "Ако това не сте били вие, сменете паролата и нулирайте двуфакторната автентикация.\n";
