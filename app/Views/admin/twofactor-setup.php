<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$secretGrouped = (string) ($data['secretGrouped'] ?? '');
$otpauthUri = (string) ($data['otpauthUri'] ?? '');
$message = (string) ($data['message'] ?? '');
?>
<main class="admin-portal-card">
<a class="admin-portal-logo" href="/"><strong>ДОМОРА</strong><span>МЕБЕЛИ И МАТРАЦИ</span></a>
<h1>Настройка на двуфакторна автентикация</h1>
<p class="admin-portal-note">Сканирайте кода в приложението за автентикация или въведете секрета ръчно.</p>
<p class="admin-portal-note"><strong id="totp-secret"><?= e($secretGrouped) ?></strong></p>
<p class="admin-portal-note"><a href="<?= e($otpauthUri) ?>">Отвори в приложението за автентикация</a></p>
<form id="twofactor-setup-form" method="post" action="/admin/2fa/setup" novalidate>
<?= csrf_field() ?>
<label for="twofactor-code">Код за потвърждение
<input id="twofactor-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" required>
</label>
<p class="admin-portal-note" id="portal-message" role="alert"<?= $message === '' ? ' hidden' : '' ?>><?= e($message) ?></p>
<button class="admin-button primary" id="portal-submit" type="submit">Потвърди</button>
</form>
</main>
