<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
?>
<main class="main-099 content-page" id="main-content" tabindex="-1">
<?php
$data = [
    'crumbs' => [
        ['label' => 'Начало', 'href' => url('/')],
        ['label' => 'Страницата не е намерена', 'current' => true],
    ],
];
require APP_ROOT . '/app/Views/partials/breadcrumbs.php';
?>
<div class="layout-102"><h1 class="heading-103">Страницата не е намерена</h1></div>
<div class="catalog-empty"><h2>Няма такава страница</h2><p>Разгледайте каталога или се върнете към началната страница.</p><a class="link-084" href="<?= e(url('/categories')) ?>">Всички категории</a> <a class="link-072" href="<?= e(url('/')) ?>">Начало</a></div>
</main>
