<?php
declare(strict_types=1);

use App\Services\ListingResult;

/** @var ListingResult $result */
$pageLinks = $result->pageLinks;
$current = $result->page;
$last = $result->pageCount;
if ($last > 1 && count($pageLinks) === $last):
    // 1 … current-1 current current+1 … last
    $shown = [];
    foreach ([1, $current - 1, $current, $current + 1, $last] as $n) {
        if ($n >= 1 && $n <= $last) {
            $shown[$n] = true;
        }
    }
    ksort($shown);
?>
<nav class="pagination" aria-label="Страници">
<?php if ($current > 1): ?>
<a class="pagination-step" rel="prev" href="<?= e($pageLinks[$current - 2]) ?>">‹ Предишна</a>
<?php else: ?>
<span class="pagination-step is-disabled" aria-hidden="true">‹ Предишна</span>
<?php endif; ?>
<ul>
<?php $previous = 0; foreach (array_keys($shown) as $n): ?>
<?php if ($n - $previous > 1): ?><li class="pagination-gap" aria-hidden="true">…</li><?php endif; ?>
<li><?php if ($n === $current): ?><span class="pagination-current" aria-current="page"><?= $n ?></span><?php else: ?><a href="<?= e($pageLinks[$n - 1]) ?>" aria-label="<?= e('Страница ' . $n) ?>"><?= $n ?></a><?php endif; ?></li>
<?php $previous = $n; endforeach; ?>
</ul>
<?php if ($current < $last): ?>
<a class="pagination-step" rel="next" href="<?= e($pageLinks[$current]) ?>">Следваща ›</a>
<?php else: ?>
<span class="pagination-step is-disabled" aria-hidden="true">Следваща ›</span>
<?php endif; ?>
</nav>
<?php endif; ?>
