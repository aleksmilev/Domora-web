<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$email = (string) ($data['email'] ?? '');
$message = (string) ($data['message'] ?? '');
$next = (string) ($data['next'] ?? '');
?>
<main class="admin-portal-card">
<a class="admin-portal-logo" href="/"><strong><?= t('shared.brandName') ?></strong><span><?= t('shared.brandTagline') ?></span></a>
<h1>Административен вход</h1>
<form id="portal-form" method="post" action="/admin/portal" novalidate>
<?= csrf_field() ?>
<?php if ($next !== ''): ?>
<input type="hidden" name="next" value="<?= e($next) ?>">
<?php endif; ?>
<label for="admin-email">Имейл
<input id="admin-email" name="email" type="email" autocomplete="username" required value="<?= e($email) ?>">
</label>
<label for="admin-password">Парола
<input id="admin-password" name="password" type="password" autocomplete="current-password" required>
</label>
<p class="admin-portal-note" id="portal-message" role="alert"<?= $message === '' ? ' hidden' : '' ?>><?= e($message) ?></p>
<button class="admin-button primary" id="portal-submit" type="submit">Вход</button>
</form>
<a class="admin-portal-note" href="/">Към потребителския сайт</a>
</main>
