<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
/** @var array{title: string, lead: ?string, sections: list<array<string, mixed>>} $page */
$page = $data['page'] ?? [];
$titleKey = (string) ($page['title'] ?? 'stores.title');
$titleText = t_raw($titleKey);

$address = t_raw('shared.address') . ', София';
$company = preg_replace('/\s*[,·]\s*ЕИК/u', ' · ЕИК', t_raw('shared.company')) ?? t_raw('shared.company');
$extraParagraph = null;
foreach ($page['sections'] ?? [] as $section) {
    foreach ($section['blocks'] ?? [] as $block) {
        if (is_array($block) && ($block[0] ?? null) === 'p' && is_string($block[1] ?? null)) {
            $extraParagraph = (string) $block[1];
            break 2;
        }
    }
}
$showroom = content_image('shared.showroom');
?>
<main class="main-099 content-page" id="main-content" tabindex="-1">
<?php
$data = [
    'crumbs' => [
        ['label' => 'Начало', 'href' => url('/')],
        ['label' => $titleText, 'current' => true],
    ],
];
require APP_ROOT . '/app/Views/partials/breadcrumbs.php';
?>
<div class="layout-102"<?= edit_attr('page.stores') ?>><h1 class="heading-103"><?= t($titleKey) ?></h1></div>
<div class="store-detail">
<div class="store-photo photo-slot">
<?php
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
<article class="store-info" id="contacts-detail">
<h2><?= t('shared.shop') ?></h2>
<dl>
<dt>Адрес</dt><dd><?= e($address) ?></dd>
<dt>Работно време</dt><dd><?= t('shared.hours') ?></dd>
<dt>Телефон</dt><dd><?= t('shared.phone') ?></dd>
<dt>Имейл</dt><dd><?= t('shared.email') ?></dd>
<dt>Фирма</dt><dd><?= e($company) ?></dd>
</dl>
<?php if ($extraParagraph !== null): ?>
<p><?= t($extraParagraph) ?></p>
<?php endif; ?>
</article>
</div>
</main>
