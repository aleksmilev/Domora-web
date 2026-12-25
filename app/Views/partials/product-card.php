<?php
declare(strict_types=1);

use App\Services\Offer;

/** @var array<string, mixed> $data */
$product = $data['product'] ?? [];
$offer = $data['offer'] ?? null;
$eager = ($data['eager'] ?? false) === true;
$headingTag = (string) ($data['headingTag'] ?? 'h3');
if ($headingTag !== 'h2' && $headingTag !== 'h3') {
    $headingTag = 'h3';
}
if (!$offer instanceof Offer || !is_array($product)) {
    return;
}

$slug = (string) ($product['slug'] ?? '');
$name = (string) ($product['name'] ?? '');
$info = (string) ($product['info'] ?? '');
$image = $product['image'] ?? null;
$isCutout = is_array($image) && (($image['isCutout'] ?? false) === true);
$alt = is_array($image) ? (string) ($image['alt'] ?? '') : '';

$hasSizes = false;
/** @var list<array<string, mixed>> $variants */
$variants = $product['variants'] ?? [];
foreach ($variants as $variant) {
    if (($variant['size'] ?? null) !== null) {
        $hasSizes = true;
        break;
    }
}

$href = url(product_path($product), $offer->size !== null ? ['size' => $offer->size] : []);
$meta = $info;
if ($hasSizes) {
    $meta = $offer->from
        ? $info
        : ('Размер ' . size_label((string) $offer->size) . ' см');
}

$badge = $offer->badge;
$ariaLabel = '';
if ($badge !== '' && $offer->oldCents !== null && $offer->oldCents > 0) {
    if (str_contains($badge, '%')) {
        $pct = (int) round((1 - ($offer->priceCents / $offer->oldCents)) * 100);
        $ariaLabel = 'Намаление ' . $pct . ' процента';
    } else {
        $ariaLabel = 'Намаление ' . $badge;
    }
}

$stockClass = 'product-card-stock' . ($offer->madeToOrder ? ' on-order' : '');
$stockText = $offer->madeToOrder ? 'По поръчка' : 'В наличност';
$action = $hasSizes ? 'Виж размерите' : 'Виж продукта';
$slotClass = 'layout-051 photo-slot' . ($isCutout ? ' isolated-photo' : '');
?>
<article class="card-057 catalogue-card"<?= is_edit_mode() ? ' data-product-id="' . e((string) ($product['id'] ?? '')) . '"' : '' ?>>
<a class="product-card-link" href="<?= e($href) ?>">
<div class="layout-058">
<div class="<?= e($slotClass) ?>">
<?php
$data = [
    'image' => is_array($image) ? $image : null,
    'alt' => $alt,
    'variant' => 'card',
    'eager' => $eager,
    'class' => '',
];
require APP_ROOT . '/app/Views/partials/picture.php';
?>
</div>
<?php if ($badge !== ''): ?>
<span class="text-059" aria-label="<?= e($ariaLabel) ?>"><?= e($badge) ?></span>
<?php endif; ?>
</div>
<div class="product-card-body">
<<?= $headingTag ?> class="product-card-name"><?= e($name) ?></<?= $headingTag ?>>
<p class="product-card-meta"><?= e($meta) ?></p>
<p class="<?= e($stockClass) ?>"><?= e($stockText) ?></p>
<div class="product-card-price">
<?php if ($offer->from): ?><span class="price-prefix">от</span><?php endif; ?>
<span class="card-price<?= $offer->oldCents !== null ? ' sale-price' : '' ?>"><?= e(money($offer->priceCents)) ?></span>
<?php if ($offer->oldCents !== null): ?><s class="card-old-price"><?= e(money($offer->oldCents)) ?></s><?php endif; ?>
</div>
<span class="product-card-action"><?= e($action) ?></span>
</div>
</a>
</article>
