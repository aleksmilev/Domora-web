<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
?>
<main class="order-shell" id="main-content" tabindex="-1">
<nav class="order-breadcrumb" aria-label="Навигация"><a href="<?= e(url('/')) ?>">Начало</a> <span>/</span> Поръчка</nav>
<h1>Завършване на поръчката</h1>
<ol class="order-stepper" aria-label="Стъпки на поръчката">
<li data-step="1" aria-current="step"><span>1</span><strong>Артикули</strong></li>
<li data-step="2"><span>2</span><strong>Лични данни</strong></li>
<li data-step="3"><span>3</span><strong>Потвърждение</strong></li>
</ol>
<div id="order-content"></div>
<noscript><p>За да изпратите поръчка, включете JavaScript.</p></noscript>
</main>
