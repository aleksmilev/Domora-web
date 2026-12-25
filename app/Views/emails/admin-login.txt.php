<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$when = (string) ($data['when'] ?? '');
$ip = (string) ($data['ip'] ?? '');
echo "Регистриран е нов вход в администрацията на " . brand_name() . ".\n";
echo "\n";
echo 'Дата и час (Европа/София): ' . $when . "\n";
echo 'IP адрес: ' . $ip . "\n";
echo "\n";
echo "Ако това не сте били вие, сменете паролата си веднага.\n";
