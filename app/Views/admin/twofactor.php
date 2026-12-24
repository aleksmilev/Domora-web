<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$message = (string) ($data['message'] ?? '');
$recovery = (bool) ($data['recovery'] ?? false);
$label = $recovery ? 'Код за възстановяване' : 'Код за потвърждение';
?>
<main class="admin-portal-card">
<a class="admin-portal-logo" href="/"><strong>ДОМОРА</strong><span>МЕБЕЛИ И МАТРАЦИ</span></a>
<h1>Двуфакторна автентикация</h1>
<form id="twofactor-form" method="post" action="/admin/2fa" novalidate>
<?= csrf_field() ?>
<label id="twofactor-label" for="twofactor-code"><?= e($label) ?>
<input id="twofactor-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" required>
</label>
<p class="admin-portal-note" id="portal-message" role="alert"<?= $message === '' ? ' hidden' : '' ?>><?= e($message) ?></p>
<button class="admin-button primary" id="portal-submit" type="submit">Потвърди</button>
</form>
<p class="admin-portal-note">
<button type="button" class="admin-linkish" id="use-recovery">Използвай код за възстановяване</button>
</p>
</main>
