<?php
declare(strict_types=1);
/** @var array<string, mixed> $data */
$image = $data['image'] ?? null;
$alt = (string) ($data['alt'] ?? '');
$variant = (string) ($data['variant'] ?? 'card');
$eager = ($data['eager'] ?? false) === true;
$class = (string) ($data['class'] ?? '');
$fetchPriorityHigh = ($data['fetchpriority'] ?? false) === true
    || ($eager && ($variant === 'hero' || ($data['main'] ?? false) === true));

$sizes = match ($variant) {
    'large' => '(max-width: 980px) 100vw, 640px',
    'hero' => '(max-width: 980px) 100vw, 900px',
    default => '(max-width: 760px) 50vw, (max-width: 1180px) 33vw, 300px',
};

if (is_array($image) && isset($image['path'], $image['thumbPath'])) {
    $large = '/uploads/' . ltrim((string) $image['path'], '/');
    $thumb = '/uploads/' . ltrim((string) $image['thumbPath'], '/');
    $width = (int) ($variant === 'card' ? ($image['thumbWidth'] ?? $image['width']) : $image['width']);
    $height = (int) ($variant === 'card' ? ($image['thumbHeight'] ?? $image['height']) : $image['height']);
    $src = $variant === 'card' ? $thumb : $large;
    $srcset = e($thumb) . ' ' . (int) ($image['thumbWidth'] ?? $width) . 'w, '
        . e($large) . ' ' . (int) ($image['width'] ?? $width) . 'w';
} else {
    $src = '/assets/img/placeholder.svg';
    $srcset = '';
    $width = 800;
    $height = 600;
}

$classAttr = $class !== '' ? ' class="' . e($class) . '"' : '';
$loading = $eager ? 'eager' : 'lazy';
?>
<img<?= $classAttr ?> src="<?= e($src) ?>"<?php if ($srcset !== ''): ?> srcset="<?= $srcset ?>" sizes="<?= e($sizes) ?>"<?php endif; ?> width="<?= e((string) $width) ?>" height="<?= e((string) $height) ?>" alt="<?= e($alt) ?>" loading="<?= e($loading) ?>" decoding="async"<?= $fetchPriorityHigh ? ' fetchpriority="high"' : '' ?>>
