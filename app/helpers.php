<?php
declare(strict_types=1);

/**
 * Global helpers.
 */

function config(string $key, mixed $default = null): mixed
{
    return \App\Core\Config::instance()->get($key, $default);
}

function e(string|int|float|null $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

function asset(string $path): string
{
    static $mtimes = [];
    $path = ltrim($path, '/');
    $file = APP_ROOT . '/public/assets/' . $path;
    if (!array_key_exists($file, $mtimes)) {
        $mtimes[$file] = is_file($file) ? (int) filemtime($file) : 0;
    }
    $v = $mtimes[$file];
    return '/assets/' . $path . ($v > 0 ? '?v=' . $v : '');
}

function upload_url(string $path): string
{
    return '/uploads/' . ltrim($path, '/');
}

/**
 * Public path of a product: /product/<9-digit public id>.
 *
 * @param array<string, mixed> $product
 */
function product_path(array $product): string
{
    return '/product/' . (int) ($product['publicId'] ?? 0);
}

/**
 * Public path of a category: /category/<9-digit public id>.
 *
 * @param array<string, mixed> $category
 */
function category_path(array $category): string
{
    return '/category/' . (int) ($category['publicId'] ?? 0);
}

/**
 * @param array<string, scalar|null> $query
 */
function url(string $path, array $query = []): string
{
    if ($path === '' || $path[0] !== '/') {
        $path = '/' . $path;
    }

    $request = \App\Core\Request::current();
    $editMode = $request !== null && ($request->attributes['editMode'] ?? false) === true;
    if ($editMode) {
        $skip = str_starts_with($path, '/admin')
            || str_starts_with($path, '/api')
            || str_starts_with($path, '/assets')
            || str_starts_with($path, '/uploads');
        if (!$skip) {
            $path = '/admin' . ($path === '/' ? '/' : $path);
        }
    }

    if ($query === []) {
        return $path;
    }

    $qs = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    // Keep / and , unescaped in values (sizes like 160/200, lists like ty0,ty1).
    $qs = str_replace(['%2F', '%2C'], ['/', ','], $qs);
    return $path . '?' . $qs;
}

function money(int $cents): string
{
    $nbsp = "\u{00A0}";
    $negative = $cents < 0;
    $cents = abs($cents);
    $euros = intdiv($cents, 100);
    $frac = $cents % 100;
    $intStr = (string) $euros;

    // Match Intl bg-BG: group only when the integer part has more than 4 digits.
    if (strlen($intStr) > 4) {
        $intStr = preg_replace('/\B(?=(\d{3})+(?!\d))/', $nbsp, $intStr) ?? $intStr;
    }

    $out = $intStr . ',' . sprintf('%02d', $frac) . $nbsp . '€';
    return $negative ? '-' . $out : $out;
}

function size_label(string $size): string
{
    return str_replace('/', ' × ', $size);
}

function plural_products(int $n): string
{
    if ($n === 1) {
        return '1 продукт';
    }
    return $n . ' продукта';
}

function content_service(): \App\Services\Content
{
    return \App\Core\Kernel::instance()->container()->get(\App\Services\Content::class);
}

/** Site name as edited in the content settings (plain text, collapsed whitespace). */
function brand_name(): string
{
    $name = trim((string) preg_replace('/\s+/u', ' ', content_service()->get('shared.brandName')));
    return $name !== '' ? $name : 'Магазин';
}

function seo(): \App\Services\Seo
{
    return \App\Core\Kernel::instance()->container()->get(\App\Services\Seo::class);
}

function t(string $key): string
{
    return e(content_service()->get($key));
}

function t_raw(string $key): string
{
    return content_service()->get($key);
}

/**
 * @return array{
 *   path: string,
 *   thumbPath: string,
 *   width: int,
 *   height: int,
 *   thumbWidth: int,
 *   thumbHeight: int,
 *   isCutout: bool,
 *   alt: string
 * }|null
 */
function content_image(string $key): ?array
{
    return content_service()->image($key);
}

function phone_text(string $text): string
{
    return str_replace('{{phone}}', t_raw('shared.phone'), $text);
}

function csrf_token(): string
{
    /** @var \App\Core\Session $session */
    $session = \App\Core\Kernel::instance()->container()->get(\App\Core\Session::class);
    return \App\Core\Csrf::token($session);
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function is_edit_mode(): bool
{
    $request = \App\Core\Request::current();
    return $request !== null && ($request->attributes['editMode'] ?? false) === true;
}

/**
 * Edit-mode host attributes for the visual editor (empty string on the public site).
 */
function edit_attr(string $groupId): string
{
    if (!is_edit_mode()) {
        return '';
    }

    $title = $groupId;
    try {
        $group = content_service()->group($groupId);
        $title = (string) ($group['title'] ?? $groupId);
        if (str_contains($title, '{first}')) {
            $firstKey = null;
            foreach ($group['fields'] ?? [] as $field) {
                if (is_string($field)) {
                    $firstKey = $field;
                    break;
                }
                if (is_array($field) && isset($field['key']) && is_string($field['key'])) {
                    $firstKey = $field['key'];
                    break;
                }
            }
            $first = $firstKey !== null ? content_service()->get($firstKey) : '';
            $title = str_replace('{first}', $first, $title);
        }
    } catch (\LogicException) {
        // Unknown group: still mark the host so the overlay can surface an error.
    }

    return ' data-edit-group="' . e($groupId) . '" data-edit-title="' . e($title) . '"';
}
