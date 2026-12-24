<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
/** @var list<string> $codes */
$codes = $data['codes'] ?? [];
$message = (string) ($data['message'] ?? '');
?>
<main class="admin-portal-card">
<a class="admin-portal-logo" href="/"><strong>ДОМОРА</strong><span>МЕБЕЛИ И МАТРАЦИ</span></a>
<h1>Кодове за възстановяване</h1>
<p class="admin-portal-note"><?= e($message) ?></p>
<ul class="admin-recovery-codes">
<?php foreach ($codes as $code): ?>
<li><code><?= e((string) $code) ?></code></li>
<?php endforeach; ?>
</ul>
<form method="post" action="/admin/2fa/setup">
<?= csrf_field() ?>
<input type="hidden" name="continue" value="1">
<button class="admin-button primary" type="submit">Продължи</button>
</form>
</main>
