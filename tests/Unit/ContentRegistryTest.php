<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Testing\TestCase;

final class ContentRegistryTest extends TestCase
{
    /** @return array{keys: array<string, mixed>, images: array<string, mixed>, groups: array<string, mixed>} */
    private function registry(): array
    {
        /** @var array{keys: array<string, mixed>, images: array<string, mixed>, groups: array<string, mixed>} $reg */
        $reg = require APP_ROOT . '/app/Content/registry.php';
        return $reg;
    }

    public function testEveryGroupFieldHasAKey(): void
    {
        $reg = $this->registry();
        foreach ($reg['groups'] as $groupId => $group) {
            foreach ($group['fields'] as $field) {
                $key = is_array($field) ? (string) $field['key'] : (string) $field;
                $this->assertTrue(
                    isset($reg['keys'][$key]),
                    "Group {$groupId} field {$key} missing from keys"
                );
            }
            foreach ($group['images'] as $imageKey) {
                $this->assertTrue(
                    isset($reg['images'][$imageKey]),
                    "Group {$groupId} image {$imageKey} missing from images"
                );
            }
        }
    }

    public function testDefaultsAreWithinLimits(): void
    {
        $limits = [
            'text' => 600,
            'email' => 600,
            'tel' => 600,
            'date' => 600,
            'long' => 12000,
        ];
        $reg = $this->registry();
        foreach ($reg['keys'] as $key => $meta) {
            $type = (string) $meta['type'];
            $max = $limits[$type] ?? 600;
            $default = (string) $meta['default'];
            $this->assertTrue(
                mb_strlen($default) <= $max,
                "Default for {$key} exceeds {$max} ({$type})"
            );
        }
    }

    public function testPagesReferenceKnownKeys(): void
    {
        $reg = $this->registry();
        $dir = APP_ROOT . '/app/Content/pages';
        foreach (glob($dir . '/*.php') ?: [] as $file) {
            /** @var array{title: string, lead: ?string, sections: list<array<string, mixed>>} $page */
            $page = require $file;
            foreach ($this->collectPageKeys($page) as $key) {
                $this->assertTrue(
                    isset($reg['keys'][$key]),
                    basename($file) . " references unknown key {$key}"
                );
            }
        }
    }

    public function testAboutHasThreeSections(): void
    {
        /** @var array{sections: list<array{heading: string}>} $about */
        $about = require APP_ROOT . '/app/Content/pages/about.php';
        $this->assertCount(3, $about['sections']);
        $reg = $this->registry();
        $headings = [];
        foreach ($about['sections'] as $section) {
            $key = (string) $section['heading'];
            $headings[] = (string) $reg['keys'][$key]['default'];
        }
        $this->assertSame(
            [
                'Обзавеждане за всеки дом',
                'Консултация и обслужване',
                'Посетете нашия магазин',
            ],
            $headings
        );
    }

    /**
     * @param array<string, mixed> $page
     * @return list<string>
     */
    private function collectPageKeys(array $page): array
    {
        $keys = [];
        $keys[] = (string) $page['title'];
        if (isset($page['lead']) && is_string($page['lead'])) {
            $keys[] = $page['lead'];
        }
        foreach ($page['sections'] as $section) {
            if (isset($section['heading']) && is_string($section['heading'])) {
                $keys[] = $section['heading'];
            }
            foreach ($section['blocks'] ?? [] as $block) {
                $keys = array_merge($keys, $this->collectBlockKeys($block));
            }
        }
        return array_values(array_unique($keys));
    }

    /**
     * @param mixed $block
     * @return list<string>
     */
    private function collectBlockKeys(mixed $block): array
    {
        if (!is_array($block) || $block === []) {
            return [];
        }
        $type = $block[0] ?? null;
        if ($type === 'p') {
            return $this->collectInlineKeys($block[1] ?? '');
        }
        if ($type === 'ul') {
            $keys = [];
            foreach ($block[1] ?? [] as $item) {
                $keys = array_merge($keys, $this->collectInlineKeys($item));
            }
            return $keys;
        }
        if ($type === 'table') {
            $keys = [];
            foreach ($block[1] ?? [] as $row) {
                foreach ($row as $cell) {
                    $keys = array_merge($keys, $this->collectInlineKeys($cell));
                }
            }
            return $keys;
        }
        return [];
    }

    /**
     * @param mixed $node
     * @return list<string>
     */
    private function collectInlineKeys(mixed $node): array
    {
        if (is_string($node)) {
            return [$node];
        }
        if (!is_array($node)) {
            return [];
        }
        // Inline sequence: [['t', key], ['a', key, href], ...]
        if ($node !== [] && is_array($node[0] ?? null)) {
            $keys = [];
            foreach ($node as $part) {
                if (!is_array($part) || !isset($part[0], $part[1])) {
                    continue;
                }
                if ($part[0] === 't' || $part[0] === 'a' || $part[0] === 's') {
                    $keys[] = (string) $part[1];
                }
            }
            return $keys;
        }
        return [];
    }
}
