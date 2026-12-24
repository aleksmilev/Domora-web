<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
/** @var array<string, mixed> $order */
$order = $data['order'];
/** @var list<array<string, mixed>> $items */
$items = $data['items'];
$brand = (string) $data['brand'];
$shop = (string) $data['shop'];
$phone = (string) $data['phone'];
$email = (string) $data['email'];
$ref = (string) ($order['reference'] ?? '');
$name = (string) ($order['customer_name'] ?? '');
$lines = [];
$lines[] = 'Здравейте, ' . $name . ',';
$lines[] = '';
$lines[] = 'Благодарим ви, че избрахте ' . $brand . '. Получихме вашата поръчка #' . $ref . '.';
$lines[] = '';
foreach ($items as $item) {
    $size = $item['size'] ?? null;
    $qty = (int) ($item['quantity'] ?? 0);
    $lineCents = (int) ($item['unit_price_cents'] ?? 0) * $qty;
    $label = (string) ($item['name'] ?? '');
    if (is_string($size) && $size !== '') {
        $label .= ' (' . size_label($size) . ' см)';
    }
    $lines[] = '• ' . $label . ' × ' . $qty . ' – ' . money($lineCents);
}
$lines[] = '';
$lines[] = 'Общо за артикулите: ' . money((int) ($order['total_cents'] ?? 0));
$lines[] = '';
if (($order['delivery_method'] ?? '') === 'pickup') {
    $lines[] = 'Начин на получаване: Вземане от магазин';
} else {
    $lines[] = 'Начин на получаване: Доставка до адрес — '
        . (string) ($order['city'] ?? '') . ', '
        . (string) ($order['address'] ?? '');
}
$lines[] = '';
$lines[] = 'Доставката и начинът на плащане се уточняват допълнително. Не се извършва онлайн плащане.';
$lines[] = '';
$lines[] = 'Наш служител ще се свърже с вас на посочения телефон или имейл, за да потвърди наличността, доставката и останалите подробности.';
$lines[] = '';
$lines[] = $shop;
$lines[] = $phone;
$lines[] = $email;
echo implode("\n", $lines);
