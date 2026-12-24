<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$name = (string) ($data['name'] ?? '');
$email = (string) ($data['email'] ?? '');
$lastLogin = (string) ($data['lastLogin'] ?? '');
$flash = (string) ($data['flash'] ?? '');
$passwordMessage = (string) ($data['passwordMessage'] ?? '');
$recoveryMessage = (string) ($data['recoveryMessage'] ?? '');
$hasTotp = (bool) ($data['hasTotp'] ?? false);
?>
<main class="admin-portal-card">
<a class="admin-portal-logo" href="/admin/"><strong>ДОМОРА</strong><span>МЕБЕЛИ И МАТРАЦИ</span></a>
<h1>Акаунт</h1>

<p class="admin-portal-note"><strong><?= e($name) ?></strong><br><?= e($email) ?></p>
<?php if ($lastLogin !== ''): ?>
<p class="admin-portal-note">Последен вход: <?= e($lastLogin) ?> (Европа/София)</p>
<?php else: ?>
<p class="admin-portal-note">Все още няма записан вход.</p>
<?php endif; ?>

<?php if ($flash !== ''): ?>
<p class="admin-portal-note" id="account-flash" role="status"><?= e($flash) ?></p>
<?php endif; ?>

<section>
<h2>Смяна на паролата</h2>
<form method="post" action="/admin/account/password" novalidate>
<?= csrf_field() ?>
<label for="current_password">Текуща парола
<input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
</label>
<label for="new_password">Нова парола
<input id="new_password" name="new_password" type="password" autocomplete="new-password" required>
</label>
<label for="new_password_confirm">Повторете новата парола
<input id="new_password_confirm" name="new_password_confirm" type="password" autocomplete="new-password" required>
</label>
<?php if ($passwordMessage !== ''): ?>
<p class="admin-portal-note" role="alert"><?= e($passwordMessage) ?></p>
<?php endif; ?>
<button class="admin-button primary" type="submit">Смени паролата</button>
</form>
</section>

<?php if ($hasTotp): ?>
<section>
<h2>Кодове за възстановяване</h2>
<form method="post" action="/admin/account/recovery-codes" novalidate>
<?= csrf_field() ?>
<label for="recovery_current_password">Текуща парола
<input id="recovery_current_password" name="current_password" type="password" autocomplete="current-password" required>
</label>
<?php if ($recoveryMessage !== ''): ?>
<p class="admin-portal-note" role="alert"><?= e($recoveryMessage) ?></p>
<?php endif; ?>
<button class="admin-button" type="submit">Генерирай нови кодове</button>
</form>
</section>
<?php endif; ?>

<form class="admin-inline-form" method="post" action="/admin/logout">
<?= csrf_field() ?>
<button class="admin-linkish" type="submit">Изход</button>
</form>
</main>
