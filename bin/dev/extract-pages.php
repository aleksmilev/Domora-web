#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

/**
 * Dev-only: extract info-page content from demo/*.html into
 * app/Content/pages/*.php and the generated block of app/Content/registry.php.
 *
 * Usage: php bin/dev/extract-pages.php
 */

$root = dirname(__DIR__, 2);
$demoDir = $root . '/demo';
$pagesDir = $root . '/app/Content/pages';
$registryPath = $root . '/app/Content/registry.php';

if (!is_dir($pagesDir)) {
    mkdir($pagesDir, 0755, true);
}

$pages = ['about', 'stores', 'delivery', 'payments', 'installments', 'returns', 'terms', 'privacy'];

$allKeys = [];
$allGroups = [];
$pageExports = [];

foreach ($pages as $name) {
    $file = $demoDir . '/' . $name . '.html';
    if (!is_file($file)) {
        fwrite(STDERR, "Missing demo page: {$file}\n");
        exit(1);
    }
    $html = file_get_contents($file);
    if ($html === false) {
        fwrite(STDERR, "Cannot read {$file}\n");
        exit(1);
    }

    $extracted = extract_page($name, $html);
    $pageExports[$name] = $extracted['page'];
    foreach ($extracted['keys'] as $key => $meta) {
        $allKeys[$key] = $meta;
    }
    $allGroups['page.' . $name] = $extracted['group'];

    $php = export_page_php($extracted['page']);
    file_put_contents($pagesDir . '/' . $name . '.php', $php);
    echo "Wrote app/Content/pages/{$name}.php\n";
}

$generated = export_generated_block($allKeys, $allGroups);
patch_registry($registryPath, $generated);
echo "Updated generated block in app/Content/registry.php\n";

/**
 * @return array{
 *   page: array<string, mixed>,
 *   keys: array<string, array{label: string, type: string, default: string, hint: ?string}>,
 *   group: array{title: string, template: string, wide: bool, fields: list<string>, images: list<string>}
 * }
 */
function extract_page(string $name, string $html): array
{
    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
    $xpath = new DOMXPath($dom);

    $meta = '';
    foreach ($xpath->query('//meta[@name="description"]') as $node) {
        if ($node instanceof DOMElement) {
            $meta = trim($node->getAttribute('content'));
            break;
        }
    }

    $titleText = '';
    foreach ($xpath->query('//h1[contains(concat(" ", normalize-space(@class), " "), " heading-103 ")]') as $node) {
        $titleText = normalize_space($node->textContent ?? '');
        break;
    }
    if ($titleText === '') {
        foreach ($xpath->query('//main//h1') as $node) {
            $titleText = normalize_space($node->textContent ?? '');
            break;
        }
    }

    $keys = [];
    $fields = [];
    $titleKey = $name . '.title';
    $keys[$titleKey] = key_meta('Заглавие на страницата', 'text', $titleText);
    $fields[] = $titleKey;

    $leadKey = null;
    $sections = [];

    if ($name === 'stores') {
        // Stores has no .info-copy; capture trailing paragraph under .store-info.
        foreach ($xpath->query('//article[contains(concat(" ", normalize-space(@class), " "), " store-info ")]/p[not(contains(concat(" ", normalize-space(@class), " "), " demo-note "))]') as $p) {
            $text = normalize_space($p->textContent ?? '');
            if ($text === '') {
                continue;
            }
            $key = $name . '.s1.p1';
            $keys[$key] = key_meta('Текст', 'long', $text);
            $fields[] = $key;
            $sections[] = [
                'heading' => null,
                'id' => 'contacts-detail',
                'blocks' => [['p', $key]],
            ];
            break;
        }
        // Shared keys used by the store block belong to other groups; still list them on this page group for editing.
        foreach (['shared.shop', 'shared.address', 'shared.hours', 'shared.phone', 'shared.email', 'shared.company'] as $sharedKey) {
            $fields[] = $sharedKey;
        }
        $images = ['shared.showroom'];
    } else {
        $images = [];
        $copy = null;
        foreach ($xpath->query('//article[contains(concat(" ", normalize-space(@class), " "), " info-copy ")]') as $node) {
            $copy = $node;
            break;
        }
        if ($copy === null) {
            throw new RuntimeException("No .info-copy on page {$name}");
        }

        $leadNodes = $xpath->query('.//p[contains(concat(" ", normalize-space(@class), " "), " info-lead ")]', $copy);
        if ($leadNodes !== false && $leadNodes->length > 0) {
            $leadText = normalize_space($leadNodes->item(0)?->textContent ?? '');
            $leadKey = $name . '.lead';
            $keys[$leadKey] = key_meta('Увод', 'long', $leadText);
            $fields[] = $leadKey;
        }

        $sectionIndex = 0;
        foreach ($copy->childNodes as $child) {
            if (!$child instanceof DOMElement || strtolower($child->tagName) !== 'section') {
                continue;
            }
            $sectionIndex++;
            $sectionId = $child->hasAttribute('id') ? $child->getAttribute('id') : null;
            $headingKey = $name . '.s' . $sectionIndex . '.h';
            $headingText = '';
            $blocks = [];
            $pIndex = 0;
            $liIndex = 0;
            $tdIndex = 0;

            foreach ($child->childNodes as $blockNode) {
                if (!$blockNode instanceof DOMElement) {
                    continue;
                }
                $tag = strtolower($blockNode->tagName);
                if ($tag === 'h2') {
                    $headingText = normalize_space($blockNode->textContent ?? '');
                    $keys[$headingKey] = key_meta('Заглавие на раздела', 'text', $headingText);
                    $fields[] = $headingKey;
                    continue;
                }
                if ($tag === 'p') {
                    if (has_class($blockNode, 'demo-note')) {
                        continue;
                    }
                    $pIndex++;
                    $base = $name . '.s' . $sectionIndex . '.p' . $pIndex;
                    [$block, $newKeys, $newFields] = parse_inline_container($blockNode, $base, 'Текст');
                    $blocks[] = $block;
                    $keys = array_merge($keys, $newKeys);
                    $fields = array_merge($fields, $newFields);
                    continue;
                }
                if ($tag === 'ul') {
                    $items = [];
                    foreach ($blockNode->getElementsByTagName('li') as $li) {
                        if ($li->parentNode !== $blockNode && !is_direct_li($li, $blockNode)) {
                            // skip nested list items owned by nested ul
                        }
                        // Only direct li children:
                    }
                    foreach ($blockNode->childNodes as $li) {
                        if (!$li instanceof DOMElement || strtolower($li->tagName) !== 'li') {
                            continue;
                        }
                        $liIndex++;
                        $base = $name . '.s' . $sectionIndex . '.li' . $liIndex;
                        [$itemBlock, $newKeys, $newFields] = parse_inline_container($li, $base, 'Елемент от списък');
                        // For ul, item is either a string key or inline sequence.
                        if ($itemBlock[0] === 'p') {
                            $items[] = $itemBlock[1];
                        } else {
                            $items[] = $itemBlock[1];
                        }
                        $keys = array_merge($keys, $newKeys);
                        $fields = array_merge($fields, $newFields);
                    }
                    $blocks[] = ['ul', $items];
                    continue;
                }
                if ($tag === 'table') {
                    $rows = [];
                    foreach ($blockNode->getElementsByTagName('tr') as $tr) {
                        $cells = [];
                        foreach ($tr->childNodes as $cell) {
                            if (!$cell instanceof DOMElement) {
                                continue;
                            }
                            $ct = strtolower($cell->tagName);
                            if ($ct !== 'td' && $ct !== 'th') {
                                continue;
                            }
                            $tdIndex++;
                            $base = $name . '.s' . $sectionIndex . '.td' . $tdIndex;
                            [$cellBlock, $newKeys, $newFields] = parse_inline_container($cell, $base, 'Текст в таблицата');
                            $cells[] = $cellBlock[1];
                            $keys = array_merge($keys, $newKeys);
                            $fields = array_merge($fields, $newFields);
                        }
                        if ($cells !== []) {
                            $rows[] = $cells;
                        }
                    }
                    $blocks[] = ['table', $rows];
                }
            }

            $sections[] = [
                'heading' => $headingKey,
                'id' => $sectionId,
                'blocks' => $blocks,
            ];
        }

        if ($name === 'delivery') {
            $fields[] = 'shared.product.delivery';
        }
    }

    $page = [
        'title' => $titleKey,
        'metaDescription' => $meta,
        'lead' => $leadKey,
        'sections' => $sections,
    ];

    $group = [
        'title' => 'Страница – ' . $titleText,
        'template' => $name,
        'wide' => true,
        'fields' => array_values(array_unique($fields)),
        'images' => $images ?? [],
    ];

    return ['page' => $page, 'keys' => $keys, 'group' => $group];
}

function is_direct_li(DOMElement $li, DOMElement $ul): bool
{
    return $li->parentNode === $ul;
}

/**
 * @return array{0: array{0: string, 1: mixed}, 1: array<string, array{label: string, type: string, default: string, hint: ?string}>, 2: list<string>}
 */
function parse_inline_container(DOMElement $el, string $baseKey, string $label): array
{
    $keys = [];
    $fields = [];

    $hasLink = false;
    foreach ($el->childNodes as $child) {
        if ($child instanceof DOMElement && strtolower($child->tagName) === 'a') {
            $hasLink = true;
            break;
        }
    }

    if (!$hasLink) {
        $text = normalize_space($el->textContent ?? '');
        $keys[$baseKey] = key_meta($label, 'long', $text);
        $fields[] = $baseKey;
        return [['p', $baseKey], $keys, $fields];
    }

    $parts = [];
    $tIndex = 0;
    $aIndex = 0;
    foreach ($el->childNodes as $child) {
        if ($child instanceof DOMText) {
            $text = $child->textContent ?? '';
            // Preserve meaningful whitespace between parts; trim only whole-node empties.
            if (trim($text) === '' && $parts === []) {
                continue;
            }
            if (trim($text) === '' && $text !== '') {
                // skip pure whitespace text nodes at edges later via normalize of neighbors
                // Keep a single space if between content.
                if ($parts !== []) {
                    $tIndex++;
                    $k = $baseKey . '.t' . $tIndex;
                    $keys[$k] = key_meta($label . ' (текст)', 'long', normalize_space($text) === '' ? ' ' : normalize_space($text));
                    // Actually for interstitial spaces, fold into adjacent or keep as ' '
                    // Simpler: skip whitespace-only nodes; links carry surrounding words in t parts.
                }
                continue;
            }
            $trimmed = normalize_space($text);
            if ($trimmed === '') {
                continue;
            }
            $tIndex++;
            $k = $baseKey . '.t' . $tIndex;
            $keys[$k] = key_meta($label . ' (текст)', 'long', $trimmed);
            $fields[] = $k;
            $parts[] = ['t', $k];
            continue;
        }
        if ($child instanceof DOMElement && strtolower($child->tagName) === 'a') {
            $aIndex++;
            $k = $baseKey . '.a' . $aIndex;
            $href = rewrite_href($child->getAttribute('href'));
            $text = normalize_space($child->textContent ?? '');
            $keys[$k] = key_meta('Текст на връзката', 'text', $text);
            $fields[] = $k;
            $parts[] = ['a', $k, $href];
            continue;
        }
        if ($child instanceof DOMElement) {
            $trimmed = normalize_space($child->textContent ?? '');
            if ($trimmed === '') {
                continue;
            }
            $tIndex++;
            $k = $baseKey . '.t' . $tIndex;
            $keys[$k] = key_meta($label . ' (текст)', 'long', $trimmed);
            $fields[] = $k;
            $parts[] = ['t', $k];
        }
    }

    if ($parts === []) {
        $text = normalize_space($el->textContent ?? '');
        $keys[$baseKey] = key_meta($label, 'long', $text);
        $fields[] = $baseKey;
        return [['p', $baseKey], $keys, $fields];
    }

    // Single text-only after filtering → simple key
    if (count($parts) === 1 && $parts[0][0] === 't') {
        $only = $parts[0][1];
        // Rename conceptually: keep the .t1 key as-is (stable).
        return [['p', $only], $keys, $fields];
    }

    return [['p', $parts], $keys, $fields];
}

function rewrite_href(string $href): string
{
    $href = trim($href);
    if ($href === '') {
        return '/';
    }
    if (preg_match('#^(https?:|mailto:|tel:)#i', $href)) {
        return $href;
    }
    $hash = '';
    if (str_contains($href, '#')) {
        [$path, $frag] = explode('#', $href, 2);
        $href = $path;
        $hash = '#' . $frag;
    }
    $map = [
        'index.html' => '/',
        'categories.html' => '/categories',
        'category.html' => '/category/mattresses',
        'product.html' => '/product/pocket',
        'about.html' => '/about',
        'stores.html' => '/stores',
        'delivery.html' => '/delivery',
        'payments.html' => '/payments',
        'installments.html' => '/installments',
        'returns.html' => '/returns',
        'terms.html' => '/terms',
        'privacy.html' => '/privacy',
        'order.html' => '/order',
        '404.html' => '/404',
    ];
    $base = basename($href) !== '' ? basename(explode('?', $href)[0]) : $href;
    if (isset($map[$base])) {
        return $map[$base] . $hash;
    }
    if (str_starts_with($href, '/')) {
        return $href . $hash;
    }
    // Bare path without .html
    $clean = preg_replace('/\.html$/i', '', $base) ?? $base;
    return '/' . ltrim($clean, '/') . $hash;
}

/**
 * @return array{label: string, type: string, default: string, hint: ?string}
 */
function key_meta(string $label, string $type, string $default): array
{
    return [
        'label' => $label,
        'type' => $type,
        'default' => $default,
        'hint' => null,
    ];
}

function has_class(DOMElement $el, string $class): bool
{
    $classes = preg_split('/\s+/', trim($el->getAttribute('class'))) ?: [];
    return in_array($class, $classes, true);
}

function normalize_space(string $s): string
{
    $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
    return trim($s);
}

/** @param array<string, mixed> $page */
function export_page_php(array $page): string
{
    $export = var_export_pretty($page, 0);
    return "<?php\ndeclare(strict_types=1);\n\nreturn {$export};\n";
}

/**
 * @param array<string, array{label: string, type: string, default: string, hint: ?string}> $keys
 * @param array<string, array{title: string, template: string, wide: bool, fields: list<string>, images: list<string>}> $groups
 */
function export_generated_block(array $keys, array $groups): string
{
    $keysExport = var_export_pretty($keys, 1);
    $groupsExport = var_export_pretty($groups, 1);
    return <<<PHP
// BEGIN GENERATED PAGES
    // Keys and groups for the 8 information pages (from bin/dev/extract-pages.php).
    \$generatedPageKeys = {$keysExport};
    \$generatedPageGroups = {$groupsExport};
// END GENERATED PAGES
PHP;
}

function patch_registry(string $path, string $generated): void
{
    if (!is_file($path)) {
        throw new RuntimeException("Registry not found: {$path}. Create the hand-written part first.");
    }
    $src = file_get_contents($path);
    if ($src === false) {
        throw new RuntimeException("Cannot read {$path}");
    }
    $begin = '// BEGIN GENERATED PAGES';
    $end = '// END GENERATED PAGES';
    $startPos = strpos($src, $begin);
    $endPos = strpos($src, $end);
    if ($startPos === false || $endPos === false || $endPos < $startPos) {
        throw new RuntimeException('Registry markers // BEGIN GENERATED PAGES … // END GENERATED PAGES not found.');
    }
    $endPos += strlen($end);
    $new = substr($src, 0, $startPos) . $generated . substr($src, $endPos);
    file_put_contents($path, $new);
}

function var_export_pretty(mixed $value, int $indent): string
{
    $pad = str_repeat('    ', $indent);
    $pad1 = str_repeat('    ', $indent + 1);
    if (is_array($value)) {
        if ($value === []) {
            return '[]';
        }
        $isList = array_is_list($value);
        $lines = ["["];
        foreach ($value as $k => $v) {
            $exported = var_export_pretty($v, $indent + 1);
            if ($isList) {
                $lines[] = $pad1 . $exported . ',';
            } else {
                $lines[] = $pad1 . var_export((string) $k, true) . ' => ' . $exported . ',';
            }
        }
        $lines[] = $pad . ']';
        return implode("\n", $lines);
    }
    if (is_string($value)) {
        return var_export($value, true);
    }
    if (is_bool($value)) {
        return $value ? 'true' : 'false';
    }
    if ($value === null) {
        return 'null';
    }
    if (is_int($value) || is_float($value)) {
        return (string) $value;
    }
    return var_export($value, true);
}
