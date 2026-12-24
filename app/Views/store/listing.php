<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
/** @var list<array{product: array<string, mixed>, offer: \App\Services\Offer}> $items */
$items = $data['items'] ?? [];
?>
<main class="main-099" id="main-content" tabindex="-1">
<div class="layout-121" id="catalog-grid">
<?php foreach ($items as $i => $item): ?>
<?php
$data = [
    'product' => $item['product'],
    'offer' => $item['offer'],
    'eager' => $i < 3,
    'headingTag' => 'h2',
];
require APP_ROOT . '/app/Views/partials/product-card.php';
?>
<?php endforeach; ?>
</div>
</main>
