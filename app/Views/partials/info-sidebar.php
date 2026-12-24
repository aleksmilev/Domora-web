<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$current = (string) ($data['current'] ?? '');
$links = [
    'delivery' => ['href' => '/delivery', 'label' => 'Доставка и монтаж'],
    'payments' => ['href' => '/payments', 'label' => 'Начини на плащане'],
    'installments' => ['href' => '/installments', 'label' => 'Покупка на изплащане'],
    'returns' => ['href' => '/returns', 'label' => 'Връщане и рекламации'],
    'about' => ['href' => '/about', 'label' => 'За нас'],
    'stores' => ['href' => '/stores', 'label' => 'Магазини'],
    'terms' => ['href' => '/terms', 'label' => 'Общи условия'],
    'privacy' => ['href' => '/privacy', 'label' => 'Поверителност и бисквитки'],
];
?>
<aside class="info-sidebar" aria-label="Информационни страници">
<h2>Информация за клиента</h2>
<?php foreach ($links as $key => $link): ?>
<a href="<?= e(url($link['href'])) ?>"<?= $current === $key ? ' aria-current="page"' : '' ?>><?= e($link['label']) ?></a>
<?php endforeach; ?>
</aside>
