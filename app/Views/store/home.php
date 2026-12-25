<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
/** @var list<string> $sections */
$sections = $data['sections'] ?? [];
/** @var list<array<string, mixed>> $navCategoryTiles */
$navCategoryTiles = $data['navCategoryTiles'] ?? [];
/** @var list<array{product: array<string, mixed>, offer: \App\Services\Offer}> $featuredCards */
$featuredCards = $data['featuredCards'] ?? [];
/** @var list<array{product: array<string, mixed>, offer: \App\Services\Offer}> $popularCards */
$popularCards = $data['popularCards'] ?? [];
$promoDateLabel = (string) ($data['promoDateLabel'] ?? '');
$mattressesPath = (string) ($data['mattressesPath'] ?? '/categories');
/** @var array<int, string> $bannerTargets */
$bannerTargets = $data['bannerTargets'] ?? [0 => url('/categories'), 1 => url('/categories')];
?>
<main class="main-027" id="main-content" tabindex="-1">
<?php foreach ($sections as $section): ?>
<?php if ($section === 'hero'): ?>
<section class="section-028">
<div class="layout-029"<?= edit_attr('home.hero') ?>>
<div class="layout-030 photo-slot banner-slot hero-photo">
<?php
$data = [
    'image' => content_image('home.hero'),
    'alt' => (content_image('home.hero')['alt'] ?? ''),
    'variant' => 'hero',
    'eager' => true,
    'fetchpriority' => true,
    'class' => '',
];
require APP_ROOT . '/app/Views/partials/picture.php';
?>
</div>
<div class="layout-031">
<span class="text-032"><?= e($promoDateLabel) ?></span>
<h1 class="heading-033"><?= t('home.promo.title') ?></h1>
<p class="paragraph-034"><?= t('home.promo.description') ?></p>
<a class="link-035" href="<?= e(url('/promotions', ['group' => 'mattresses'])) ?>"><?= t('home.promo.cta') ?></a>
</div>
</div>
<div class="layout-036">
<a class="link-037" href="<?= e($bannerTargets[0] ?? url('/categories')) ?>"<?= edit_attr('home.banner.0') ?>>
<div class="layout-038 photo-slot banner-slot">
<?php
$img0 = content_image('home.banner.0');
$data = [
    'image' => $img0,
    'alt' => $img0['alt'] ?? '',
    'variant' => 'large',
    'eager' => false,
    'class' => '',
];
require APP_ROOT . '/app/Views/partials/picture.php';
?>
</div>
<span class="text-039"><?= t('home.banner.0.title') ?><br><span class="text-040"><?= t('home.banner.0.subtitle') ?></span></span>
</a>
<a class="link-041" href="<?= e($bannerTargets[1] ?? url('/categories')) ?>"<?= edit_attr('home.banner.1') ?>>
<div class="layout-042 photo-slot banner-slot sofa-photo">
<?php
$img1 = content_image('home.banner.1');
$data = [
    'image' => $img1,
    'alt' => $img1['alt'] ?? '',
    'variant' => 'large',
    'eager' => false,
    'class' => '',
];
require APP_ROOT . '/app/Views/partials/picture.php';
?>
</div>
<span class="text-039"><?= t('home.banner.1.title') ?><br><span class="text-040"><?= t('home.banner.1.subtitle') ?></span></span>
</a>
</div>
</section>
<?php elseif ($section === 'services'): ?>
<section class="section-043">
<a class="layout-044 service-link" href="<?= e(url('/delivery')) ?>"<?= edit_attr('home.service.0') ?>><svg class="i icon-045" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h11v10H3zM14 10h4l3 3v3h-7zM7.5 19a1.5 1.5 0 1 0 0-3a1.5 1.5 0 0 0 0 3zM17.5 19a1.5 1.5 0 1 0 0-3a1.5 1.5 0 0 0 0 3z"></path></svg><span><b class="b-046"><?= t('home.service.0.title') ?></b><span class="text-017"><?= t('home.service.0.description') ?></span></span></a>
<a class="layout-044 service-link" href="<?= e(url('/delivery')) ?>#assembly"<?= edit_attr('home.service.1') ?>><svg class="i icon-045" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 6a4 4 0 0 0-5 5l-5 5v3h3l5-5a4 4 0 0 0 5-5l-2.5 2.5L12 9z"></path></svg><span><b class="b-046"><?= t('home.service.1.title') ?></b><span class="text-017"><?= t('home.service.1.description') ?></span></span></a>
<a class="layout-044 service-link" href="<?= e(url('/installments')) ?>"<?= edit_attr('home.service.2') ?>><svg class="i icon-045" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18v12H3zM3 10h18M7 15h4"></path></svg><span><b class="b-046"><?= t('home.service.2.title') ?></b><span class="text-017"><?= t('home.service.2.description') ?></span></span></a>
<a class="layout-044 service-link" href="<?= e(url('/returns')) ?>"<?= edit_attr('home.service.3') ?>><svg class="i icon-045" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6zM9 12l2 2 4-4"></path></svg><span><b class="b-046"><?= t('home.service.3.title') ?></b><span class="text-017"><?= t('home.service.3.description') ?></span></span></a>
</section>
<?php elseif ($section === 'categories'): ?>
<section class="section-047" id="categories">
<div class="layout-073"<?= edit_attr('home.section.0') ?>><h2 class="heading-074"><?= t('home.section.0') ?></h2><a class="link-055" href="<?= e(url('/categories')) ?>"><?= t('home.section.0.cta') ?></a></div>
<div class="layout-049">
<?php foreach ($navCategoryTiles as $category): ?>
<?php
    $slug = (string) $category['slug'];
    $name = (string) $category['name'];
    $image = $category['image'] ?? null;
    $alt = (string) ($category['imageAlt'] ?? $name);
    if ($alt === '' && is_array($image)) {
        $alt = (string) ($image['alt'] ?? $name);
    }
    $isCutout = is_array($image) && (($image['isCutout'] ?? false) === true);
    $slotClass = 'layout-051 photo-slot' . ($isCutout ? ' isolated-photo' : '') . ($slug === 'sofas' ? ' sofa-photo' : '');
?>
<a class="link-050" href="<?= e(url(category_path($category))) ?>"><div class="<?= e($slotClass) ?>">
<?php
$data = [
    'image' => is_array($image) ? $image : null,
    'alt' => $alt !== '' ? $alt : $name,
    'variant' => 'card',
    'eager' => false,
    'class' => '',
];
require APP_ROOT . '/app/Views/partials/picture.php';
?>
</div><span class="text-052"><?= e($name) ?></span></a>
<?php endforeach; ?>
</div>
</section>
<?php elseif ($section === 'offers'): ?>
<section class="section-047" id="offers">
<div class="layout-053"<?= edit_attr('home.section.1') ?>>
<h2 class="heading-054"><?= t('home.section.1') ?></h2>
<a class="link-055" href="<?= e(url('/promotions')) ?>"><?= t('home.section.1.cta') ?></a>
</div>
<div class="layout-056" id="home-offers">
<?php foreach ($featuredCards as $i => $item): ?>
<?php
$data = [
    'product' => $item['product'],
    'offer' => $item['offer'],
    'eager' => $i < 3,
    'headingTag' => 'h3',
];
require APP_ROOT . '/app/Views/partials/product-card.php';
?>
<?php endforeach; ?>
</div>
</section>
<?php elseif ($section === 'guides'): ?>
<section class="section-068">
<div class="layout-069"<?= edit_attr('home.feature.0') ?>>
<span class="text-070"><?= t('home.feature.0.0') ?></span>
<span class="text-071"><?= e(phone_text(t_raw('home.feature.0.1'))) ?></span>
<a class="link-072" href="<?= e(url($mattressesPath)) ?>"><?= t('home.feature.0.cta') ?></a>
</div>
<div class="layout-069"<?= edit_attr('home.feature.1') ?>>
<span class="text-070"><?= t('home.feature.1.0') ?></span>
<span class="text-071"><?= t('home.feature.1.1') ?></span>
<a class="link-072" href="<?= e(url('/stores')) ?>#contacts-detail"><?= t('home.feature.1.cta') ?></a>
</div>
</section>
<?php elseif ($section === 'popular'): ?>
<section class="section-047">
<div class="layout-073"<?= edit_attr('home.section.2') ?>>
<h2 class="heading-074"><?= t('home.section.2') ?></h2>
<a class="link-055" href="<?= e(url($mattressesPath)) ?>"><?= t('home.section.2.cta') ?></a>
</div>
<div class="layout-056" id="home-mattresses">
<?php foreach ($popularCards as $i => $item): ?>
<?php
$data = [
    'product' => $item['product'],
    'offer' => $item['offer'],
    'eager' => $i < 3,
    'headingTag' => 'h3',
];
require APP_ROOT . '/app/Views/partials/product-card.php';
?>
<?php endforeach; ?>
</div>
</section>
<?php elseif ($section === 'stores'): ?>
<section class="section-047" id="stores"<?= edit_attr('home.store') ?>>
<h2 class="heading-048"><?= t('home.section.3') ?></h2>
<div class="layout-079">
<div class="layout-080 photo-slot">
<?php
$showroom = content_image('shared.showroom');
$data = [
    'image' => $showroom,
    'alt' => $showroom['alt'] ?? '',
    'variant' => 'large',
    'eager' => false,
    'class' => '',
];
require APP_ROOT . '/app/Views/partials/picture.php';
?>
</div>
<div class="layout-081">
<span class="text-082"><?= t('shared.shop') ?></span>
<span><?= t('shared.address') ?></span>
<span>Работно време: <?= t('shared.hours') ?></span>
<span>Телефон: <b><?= t('shared.phone') ?></b></span>
<span class="text-083"><?= t('home.shop.description') ?></span>
<a class="link-084" href="<?= e(url('/stores')) ?>"><?= t('home.shop.cta') ?></a>
</div>
</div>
</section>
<?php endif; ?>
<?php endforeach; ?>
</main>
