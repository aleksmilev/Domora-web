<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
/** @var array{title: string, metaDescription?: string, lead: ?string, sections: list<array<string, mixed>>} $page */
$page = $data['page'] ?? [];
$current = (string) ($data['current'] ?? '');
$titleKey = (string) ($page['title'] ?? '');
$titleText = t_raw($titleKey);

/**
 * @param mixed $node
 */
$renderInline = static function (mixed $node) use (&$renderInline): string {
    if (is_string($node)) {
        return t($node);
    }
    if (!is_array($node)) {
        return '';
    }
    // Sequence of inline parts
    if ($node !== [] && is_array($node[0] ?? null)) {
        $html = '';
        foreach ($node as $part) {
            if (!is_array($part) || !isset($part[0], $part[1])) {
                continue;
            }
            // 't' = editable text key; 's' = a shared value (phone, address…) printed as is.
            if ($part[0] === 't' || $part[0] === 's') {
                $html .= t((string) $part[1]);
            } elseif ($part[0] === 'a') {
                $href = (string) ($part[2] ?? '/');
                $html .= '<a class="inline-link" href="' . e(url($href)) . '">' . t((string) $part[1]) . '</a>';
            }
        }
        return $html;
    }
    return '';
};
?>
<main class="main-099 content-page" id="main-content" tabindex="-1">
<?php
$data = [
    'crumbs' => [
        ['label' => 'Начало', 'href' => url('/')],
        ['label' => $titleText, 'current' => true],
    ],
];
require APP_ROOT . '/app/Views/partials/breadcrumbs.php';
?>
<div class="layout-102"<?= $current !== '' ? edit_attr('page.' . $current) : '' ?>><h1 class="heading-103"><?= t($titleKey) ?></h1></div>
<div class="info-layout">
<article class="info-copy">
<?php if (!empty($page['lead'])): ?>
<p class="info-lead"><?= t((string) $page['lead']) ?></p>
<?php endif; ?>
<?php foreach ($page['sections'] ?? [] as $section): ?>
<?php
    $sectionId = $section['id'] ?? null;
    $headingKey = $section['heading'] ?? null;
    $idAttr = is_string($sectionId) && $sectionId !== '' ? ' id="' . e($sectionId) . '"' : '';
?>
<section<?= $idAttr ?>>
<?php if (is_string($headingKey) && $headingKey !== ''): ?>
<h2><?= t($headingKey) ?></h2>
<?php endif; ?>
<?php foreach ($section['blocks'] ?? [] as $block): ?>
<?php
    if (!is_array($block) || $block === []) {
        continue;
    }
    $type = $block[0] ?? null;
    if ($type === 'p') {
        echo '<p>' . $renderInline($block[1] ?? '') . '</p>';
    } elseif ($type === 'ul') {
        echo '<ul>';
        foreach ($block[1] ?? [] as $item) {
            echo '<li>' . $renderInline($item) . '</li>';
        }
        echo '</ul>';
    } elseif ($type === 'table') {
        echo '<table><tbody>';
        foreach ($block[1] ?? [] as $row) {
            echo '<tr>';
            foreach ($row as $cell) {
                echo '<td>' . $renderInline($cell) . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table>';
    }
?>
<?php endforeach; ?>
</section>
<?php endforeach; ?>
</article>
<?php
$data = ['current' => $current];
require APP_ROOT . '/app/Views/partials/info-sidebar.php';
?>
</div>
</main>
