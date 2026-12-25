<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$panelUrl = (string) ($data['adminPanelUrl'] ?? '/admin/');
?>
<div class="viewer-bar" role="navigation" aria-label="Административна лента">
<div class="viewer-bar-inner">
<a class="viewer-bar-panel" href="<?= e($panelUrl) ?>">Админ панел – потребителски изглед</a>
<form method="post" action="<?= e(url('/admin/logout')) ?>"><?= csrf_field() ?><button type="submit">Изход</button></form>
</div>
</div>
