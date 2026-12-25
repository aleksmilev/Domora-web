<?php
declare(strict_types=1);

use App\Services\Offer;
use App\Services\PriceResult;

/** @var array<string, mixed> $data */
/** @var array{
 *   product: array<string, mixed>,
 *   size: ?string,
 *   sizes: list<string>,
 *   variantsJson: list<array<string, mixed>>,
 *   price: PriceResult,
 *   stockText: string,
 *   specs: list<array{label: string, value: string}>,
 *   gallery: list<array<string, mixed>>,
 *   related: list<array{product: array<string, mixed>, offer: Offer}>,
 *   installmentCents: int,
 *   saveText: string
 * } $view */
$view = $data['view'];
$product = $view['product'];
$price = $view['price'];
$sizeOptions = $view['sizes'];
$selected = $view['size'];
$gallery = $view['gallery'];
$related = $view['related'];
$primarySlug = $data['primarySlug'] ?? null;
$primaryName = $data['primaryName'] ?? null;

$mainImage = $gallery[0] ?? ($product['image'] ?? null);
$isCutout = is_array($mainImage) && (($mainImage['isCutout'] ?? false) === true);
$badge = $price->oldCents !== null ? \App\Services\Pricing::badge($price) : '';
$hasOld = $price->oldCents !== null;
$stockOrder = str_starts_with($view['stockText'], 'По поръчка');

$crumbs = [
    ['label' => 'Начало', 'href' => url('/')],
    ['label' => 'Категории', 'href' => url('/categories')],
];
if (is_string($primarySlug) && $primarySlug !== '') {
    $crumbs[] = [
        'label' => is_string($primaryName) && $primaryName !== '' ? $primaryName : $primarySlug,
        'href' => url((string) ($data['primaryPath'] ?? '/categories')),
    ];
} else {
    $crumbs[] = ['label' => 'Без категория', 'href' => url('/categories')];
}
$crumbs[] = [
    'label' => (string) $product['name'],
    'current' => true,
    'id' => 'product-crumb',
];

$productData = [
    'slug' => (string) $product['slug'],
    'variants' => $view['variantsJson'],
    'selected' => $selected,
];
$productJson = json_encode(
    $productData,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);
if ($productJson === false) {
    $productJson = '{}';
}
?>
<main class="main-099" id="main-content" tabindex="-1"<?= is_edit_mode() ? ' data-product-id="' . e((string) ($product['id'] ?? '')) . '"' : '' ?>>
<?php
$data['crumbs'] = $crumbs;
$data['ld'] = true;
require APP_ROOT . '/app/Views/partials/breadcrumbs.php';
?>
<div class="layout-126">
<div class="layout-127">
<div class="layout-128">
<div class="layout-129 photo-slot<?= $isCutout ? ' isolated-photo' : '' ?>" id="product-image">
<?php
$data = [
    'image' => is_array($mainImage) ? $mainImage : null,
    'alt' => is_array($mainImage) ? (string) ($mainImage['alt'] ?? '') : '',
    'variant' => 'large',
    'eager' => true,
    'fetchpriority' => true,
    'main' => true,
    'class' => '',
];
require APP_ROOT . '/app/Views/partials/picture.php';
?>
</div>
<span class="text-130" id="product-discount"<?= $badge === '' ? ' hidden' : '' ?>><?= e($badge) ?></span>
<button class="photo-zoom" type="button" aria-label="Увеличи снимката"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><circle cx="10" cy="10" r="6"></circle><path d="M14.4 14.4L21 21M10 7v6M7 10h6"></path></svg></button>
</div>
<p class="photo-caption">Илюстративни снимки. Реалният модел може да се различава.</p>
<div class="layout-131" id="product-thumbs" role="group" aria-label="Допълнителни илюстрации"<?= count($gallery) < 2 ? ' hidden' : '' ?>>
<?php foreach ($gallery as $i => $image): ?>
<?php
    $large = '/uploads/' . ltrim((string) $image['path'], '/');
    $thumb = '/uploads/' . ltrim((string) $image['thumbPath'], '/');
    $pressed = $i === 0;
    $wrapClass = $pressed ? 'layout-132' : 'layout-134';
    $slotCutout = !empty($image['isCutout']) ? ' isolated-photo' : '';
    $n = $i + 1;
?>
<button type="button" class="thumbnail-control" aria-pressed="<?= $pressed ? 'true' : 'false' ?>" aria-label="<?= e('Изображение ' . $n) ?>" data-large="<?= e($large) ?>" data-width="<?= e((string) $image['width']) ?>" data-height="<?= e((string) $image['height']) ?>" data-alt="<?= e((string) ($image['alt'] ?? '')) ?>">
<div class="<?= e($wrapClass) ?>"><div class="layout-133 photo-slot<?= e($slotCutout) ?>"><img src="<?= e($thumb) ?>" width="<?= e((string) $image['thumbWidth']) ?>" height="<?= e((string) $image['thumbHeight']) ?>" alt="<?= e((string) ($image['alt'] ?? '')) ?>" loading="lazy" decoding="async"></div></div>
</button>
<?php endforeach; ?>
</div>
</div>
<div class="layout-135">
<h1 class="heading-136" id="product-title"><?= e((string) $product['name']) ?></h1>
<div class="layout-137"><span id="product-code">Код: <?= e((string) $product['code']) ?></span><span class="text-138<?= $stockOrder ? ' stock-order' : '' ?>" id="product-stock"><?= e($view['stockText']) ?></span><span id="product-firmness" hidden></span></div>
<div class="layout-139" aria-live="polite" aria-atomic="true">
<?php if ($view['variantsJson'] === []): ?>
<div class="layout-140"><span class="text-141">Цена при запитване</span></div>
<?php else: ?>
<div class="layout-140"><span class="text-141"><span id="p-price"><?= e(money($price->priceCents)) ?></span></span><s class="s-142"<?= $hasOld ? '' : ' hidden' ?>><span id="p-old"><?= $hasOld ? e(money((int) $price->oldCents)) : '' ?></span></s></div>
<span class="text-143"><span id="p-save"><?= e($view['saveText']) ?></span></span>
<span class="text-143"><a class="inline-link" href="<?= e(url('/installments')) ?>">Ориентировъчно на изплащане</a>: 12 × <span id="p-installment"><?= e(money($view['installmentCents'])) ?></span></span>
<?php endif; ?>
</div>
<div class="layout-144" id="product-sizes"<?= $sizeOptions === [] ? ' hidden' : '' ?>>
<span class="text-112" id="size-label">Размер (см)</span>
<form method="get" id="size-form">
<div class="layout-145" role="group" aria-labelledby="size-label">
<?php foreach ($sizeOptions as $size): ?>
<button type="submit" name="size" value="<?= e($size) ?>" class="szb button-146" aria-pressed="<?= $selected === $size ? 'true' : 'false' ?>"><?= e($size) ?></button>
<?php endforeach; ?>
</div>
</form>
<a class="link-147" href="<?= e(url('/stores')) ?>#contacts-detail">Нужен ви е друг размер? Свържете се с нас</a>
</div>
<div id="product-cart" class="product-cart-action" hidden>
<label class="product-cart-quantity"><span>Количество</span>
<input class="order-quantity" type="number" min="1" max="99" value="1" aria-label="Количество">
</label>
<button type="button" class="order-button order-primary">Добави в количката</button>
<p class="product-cart-message" role="status"></p>
</div>
<div class="layout-154">
<span class="text-155">Информация в магазина: <a class="inline-link" href="<?= e(url('/stores')) ?>#contacts-detail"><b><?= t('shared.phone') ?></b></a></span>
<span class="text-155"><a class="inline-link" href="<?= e(url('/delivery')) ?>" id="product-delivery"><?= t('shared.product.delivery') ?></a></span>
<span class="text-156"><a class="inline-link" href="<?= e(url('/returns')) ?>">Връщане и гаранция</a></span>
</div>
</div>
</div>

<section class="section-157"<?= edit_attr('product.sections') ?>>
<div>
<div class="layout-073"><h2 class="heading-074"><?= t('product.section.0') ?></h2></div>
<?php
// Imported descriptions keep their bullets inline ("… • Две ядра • Три вида …"): break the lines at each bullet.
$descriptionHtml = nl2br(e(trim((string) preg_replace('/\s*[•·]\s*/u', "\n• ", (string) ($product['description'] ?? '')))), false);
?>
<p class="paragraph-158" id="product-desc"><?= $descriptionHtml ?></p>
<p class="paragraph-159" id="product-desc2">За точни размери, материали и наличност проверете информацията в магазина.</p>
</div>
<div>
<div class="layout-073"><h2 class="heading-074"><?= t('product.section.1') ?></h2></div>
<table class="t table-160" aria-label="Характеристики на продукта">
<tbody id="product-specs">
<?php foreach ($view['specs'] as $spec): ?>
<tr><th class="th-161" scope="row"><?= e((string) $spec['label']) ?></th><td class="td-162"><?= e((string) $spec['value']) ?></td></tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</section>

<section class="section-047" id="related-section"<?= $related === [] ? ' hidden' : '' ?>><div class="layout-073"><h2 class="heading-074"><?= t('product.section.2') ?></h2></div><div class="layout-056" id="related-grid">
<?php foreach ($related as $i => $item): ?>
<?php
$data = [
    'product' => $item['product'],
    'offer' => $item['offer'],
    'eager' => false,
    'headingTag' => 'h3',
];
require APP_ROOT . '/app/Views/partials/product-card.php';
?>
<?php endforeach; ?>
</div></section>
<dialog class="image-dialog" aria-label="Увеличена илюстрация"><button class="dialog-close" type="button" aria-label="Затвори снимката">×</button><img alt=""><p>Илюстративна снимка</p></dialog>
<script type="application/json" id="product-data"><?= $productJson ?></script>
</main>
