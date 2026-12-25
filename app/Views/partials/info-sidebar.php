<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$current = (string) ($data['current'] ?? '');
// Grouped for the sidebar (the footer keeps its own order): the company, then shopping help, then legal.
$groups = [
    [
        'about' => ['href' => '/about', 'label' => 'За нас'],
    ],
    [
        'delivery' => ['href' => '/delivery', 'label' => 'Доставка и монтаж'],
        'payments' => ['href' => '/payments', 'label' => 'Начини на плащане'],
        'installments' => ['href' => '/installments', 'label' => 'Покупка на изплащане'],
        'returns' => ['href' => '/returns', 'label' => 'Връщане и рекламации'],
    ],
    [
        'terms' => ['href' => '/terms', 'label' => 'Общи условия'],
        'privacy' => ['href' => '/privacy', 'label' => 'Поверителност и бисквитки'],
    ],
];
?>
<aside class="info-sidebar" aria-label="Информационни страници">
<h2>Информация за клиента</h2>
<?php foreach ($groups as $groupIndex => $links): ?>
<?php $first = true; foreach ($links as $key => $link): ?>
<a<?= $groupIndex > 0 && $first ? ' class="info-sidebar-group-start"' : '' ?> href="<?= e(url($link['href'])) ?>"<?= $current === $key ? ' aria-current="page"' : '' ?>><?= e($link['label']) ?></a>
<?php $first = false; endforeach; ?>
<?php endforeach; ?>
</aside>
