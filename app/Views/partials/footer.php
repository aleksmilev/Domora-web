<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$year = (int) ($data['sofiaYear'] ?? (int) date('Y'));
$companyRaw = t_raw('shared.company');
$companyName = preg_split('/\s*[,·]\s*ЕИК/u', $companyRaw, 2)[0] ?? $companyRaw;
$companyName = trim((string) $companyName);
?>
<footer class="footer-085" id="contacts">
<div class="layout-086">
<div class="layout-087"<?= edit_attr('shared.footer') ?>>
<h2 class="text-088">Контакти</h2>
<span><?= t('shared.company') ?></span>
<span><?= t('shared.address') ?></span>
<span><?= t('shared.phone') ?></span>
<span><?= t('shared.email') ?></span>
<a class="footer-contact-link" href="<?= e(url('/stores')) ?>">Работно време и контакти</a>
</div>
<div class="layout-089">
<h2 class="text-090">За клиента</h2>
<a class="link-006" href="<?= e(url('/delivery')) ?>">Доставка и монтаж</a>
<a class="link-006" href="<?= e(url('/payments')) ?>">Начини на плащане</a>
<a class="link-006" href="<?= e(url('/installments')) ?>">Покупка на изплащане</a>
<a class="link-006" href="<?= e(url('/returns')) ?>">Връщане и рекламации</a>
</div>
<div class="layout-089">
<h2 class="text-090">Информация</h2>
<a class="link-006" href="<?= e(url('/categories')) ?>">Всички категории</a>
<a class="link-006" href="<?= e(url('/about')) ?>">За нас</a>
<a class="link-006" href="<?= e(url('/stores')) ?>">Магазини</a>
<a class="link-006" href="<?= e(url('/terms')) ?>">Общи условия</a>
<a class="link-006" href="<?= e(url('/privacy')) ?>">Поверителност и бисквитки</a>
</div>

</div>
<div class="layout-097">
<div class="layout-098"><span>© <?= e((string) $year) ?> <?= e($companyName) ?>. Всички права запазени.</span><span>Цените са в евро с включен ДДС</span></div>
</div>
</footer>
