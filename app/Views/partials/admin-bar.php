<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$onManage = ($data['adminTemplate'] ?? '') === 'manage';
?>
<div class="admin-toolbar" role="navigation" aria-label="Административна навигация">
<div class="admin-toolbar-inner">
<a class="admin-brand" href="<?= e(url('/admin/')) ?>"><svg class="admin-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 8 3v6c0 5-4 8-8 10-4-2-8-5-8-10V6zM8 12l3 3 5-6"></path></svg>Административен панел</a>
<div class="admin-toolbar-actions">
<a href="<?= e(url('/admin/manage')) ?>"<?= $onManage ? ' aria-current="page"' : '' ?>>Управление</a>
<a href="<?= e(url('/admin/account')) ?>">Профил</a>
<form method="post" action="<?= e(url('/admin/logout')) ?>"><?= csrf_field() ?><button type="submit">Изход</button></form>
</div>
</div>
</div>
