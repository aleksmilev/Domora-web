<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$panelUrl = (string) ($data['adminPanelUrl'] ?? '/admin/');
?>
<div class="viewer-bar" role="navigation" aria-label="Административна лента">
<div class="viewer-bar-inner">
<a class="viewer-bar-panel" href="<?= e($panelUrl) ?>"><svg class="viewer-bar-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 8 3v6c0 5-4 8-8 10-4-2-8-5-8-10V6zM8 12l3 3 5-6"></path></svg>Админ панел – потребителски изглед</a>
<form method="post" action="<?= e(url('/admin/logout')) ?>"><?= csrf_field() ?><button type="submit">Изход</button></form>
</div>
</div>
