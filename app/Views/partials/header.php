<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
?>
<header class="header-007 storefront-header">
<button type="button" class="menu-toggle" aria-label="Отвори менюто" aria-expanded="false" aria-controls="storefront-nav"><svg class="i" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"></path></svg></button>
<a class="link-008" href="<?= e(url('/')) ?>" aria-label="<?= e(t_raw('shared.brandName')) ?> – начало"><div class="layout-009 demo-logo" aria-label="<?= e(t_raw('shared.brandName')) ?>, мебели и матраци"><span class="demo-logo-name"><?= t('shared.brandName') ?></span><span class="demo-logo-caption"><?= t('shared.brandTagline') ?></span></div></a>
<form class="layout-010 storefront-search" action="<?= e(url('/search')) ?>" method="get" role="search" data-base="<?= is_edit_mode() ? e('/admin') : '' ?>">
<label class="label-011" for="store-search">Търсене на продукти</label>
<input class="input-012" id="store-search" name="q" type="search" placeholder="Матрак 160/200, ъглов диван…">
<button class="button-013" type="submit">Търси</button>
</form>
<a class="layout-014 storefront-contact" href="<?= e(url('/stores')) ?>" aria-label="Контакти и магазини"<?= edit_attr('shared.header') ?>><svg class="i icon-015" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h3l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v3a2 2 0 0 1-2 2A16 16 0 0 1 4 5a2 2 0 0 1 2-2z"></path></svg><span class="text-016"><span class="text-017">Контакти и поръчки</span><span class="text-018"><?= t('shared.phone') ?></span></span><span class="mobile-contact-label">Контакти</span></a>
</header>
