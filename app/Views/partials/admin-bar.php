<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$onManage = ($data['adminTemplate'] ?? '') === 'manage';
$editProductId = $data['editProductId'] ?? null;
$editProductId = is_int($editProductId)
    ? $editProductId
    : (is_string($editProductId) && ctype_digit($editProductId) ? (int) $editProductId : null);
// The public twin of the page being edited (query kept); CMS pages go to the storefront home.
$userViewUrl = '/';
$currentRequest = \App\Core\Request::current();
if ($currentRequest !== null && ($currentRequest->attributes['editMode'] ?? false) === true) {
    $userViewUrl = $currentRequest->path();
    $userViewQuery = http_build_query($currentRequest->queryAll(), '', '&', PHP_QUERY_RFC3986);
    if ($userViewQuery !== '') {
        $userViewUrl .= '?' . $userViewQuery;
    }
}
?>
<div class="admin-toolbar" role="navigation" aria-label="Административна навигация">
<div class="admin-toolbar-inner">
<a class="admin-brand" href="<?= e(url('/admin/')) ?>"><svg class="admin-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 8 3v6c0 5-4 8-8 10-4-2-8-5-8-10V6zM8 12l3 3 5-6"></path></svg>Административен панел</a>
<div class="admin-toolbar-actions">
<a href="<?= e($userViewUrl) ?>">Потребителски изглед</a>
<a href="<?= e(url('/admin/manage')) ?>"<?= $onManage ? ' aria-current="page"' : '' ?>>Управление</a>
<?php if ($editProductId !== null && ($data['adminTemplate'] ?? '') === 'product'): ?>
<a href="<?= e(url('/admin/manage', ['tab' => 'products', 'edit' => (string) $editProductId])) ?>">Редактирай продукта</a>
<?php endif; ?>
<a href="<?= e(url('/admin/account')) ?>">Парола</a>
<form method="post" action="<?= e(url('/admin/logout')) ?>"><?= csrf_field() ?><button type="submit">Изход</button></form>
</div>
</div>
</div>
