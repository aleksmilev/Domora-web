<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
/** @var array<string, mixed> $order */
$order = $data['order'];
/** @var list<array<string, mixed>> $items */
$items = $data['items'];
$adminUrl = (string) $data['adminUrl'];
$ref = (string) ($order['reference'] ?? '');
$lines = [];
$lines[] = 'Нова поръчка #' . $ref;
$lines[] = '';
$lines[] = 'Клиент: ' . (string) ($order['customer_name'] ?? '');
$lines[] = 'Телефон: ' . (string) ($order['phone'] ?? '');
$lines[] = 'Имейл: ' . (string) ($order['email'] ?? '');
$lines[] = '';
if (($order['delivery_method'] ?? '') === 'pickup') {
    $lines[] = 'Начин на получаване: Вземане от магазин';
} else {
    $lines[] = 'Начин на получаване: Доставка до адрес';
    $lines[] = 'Населено място: ' . (string) ($order['city'] ?? '');
    $lines[] = 'Пощенски код: ' . (string) ($order['postal_code'] ?? '');
    $lines[] = 'Адрес: ' . (string) ($order['address'] ?? '');
}
$notes = trim((string) ($order['notes'] ?? ''));
if ($notes !== '') {
    $lines[] = '';
    $lines[] = 'Указания: ' . $notes;
}
$lines[] = '';
$lines[] = 'Артикули:';
foreach ($items as $item) {
    $size = $item['size'] ?? null;
    $qty = (int) ($item['quantity'] ?? 0);
    $lineCents = (int) ($item['unit_price_cents'] ?? 0) * $qty;
    $row = '• ' . (string) ($item['name'] ?? '')
        . ' [' . (string) ($item['code'] ?? '') . ']';
    if (is_string($size) && $size !== '') {
        $row .= ' (' . size_label($size) . ' см)';
    }
    $row .= ' × ' . $qty . ' – ' . money($lineCents);
    $lines[] = $row;
}
$lines[] = '';
$lines[] = 'Общо: ' . money((int) ($order['total_cents'] ?? 0));
$lines[] = '';
$lines[] = 'Админ: ' . $adminUrl;
echo implode("\n", $lines);
