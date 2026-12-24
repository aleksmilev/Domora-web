<?php
declare(strict_types=1);

namespace App\Services;

final class CatalogSearch
{
    /** Copied from demo/assets/app.js lines 127–135. */
    public const SYNONYMS = [
        'канапе' => ['диван'],
        'канапета' => ['диван'],
        'дивани' => ['диван'],
        'софа' => ['диван'],
        'секции' => ['гардероб'],
        'матраци' => ['матрак', 'топ матрак'],
        'топер' => ['топ матрак'],
        'топери' => ['топ матрак'],
        'спални' => ['спалня', 'спални комплекти', 'легло'],
        'спалня' => ['спални комплекти', 'легло'],
        'легла' => ['легло'],
        'гардероби' => ['гардероб'],
        'кухненски' => ['кухня', 'кухни'],
        'кухни' => ['кухня'],
        'столове' => ['стол', 'стола'],
        'трапезария' => ['трапезна', 'трапезни', 'маси'],
        'възглавници' => ['възглавница'],
        'протектори' => ['протектор'],
        'детски' => ['детска'],
        'пружинен' => ['пружини'],
        'мемори' => ['мемори пяна'],
        'латексов' => ['латекс'],
    ];

    public static function normalize(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        if (class_exists(\Normalizer::class)) {
            $normalized = \Normalizer::normalize($s, \Normalizer::FORM_KC);
            if (is_string($normalized)) {
                $s = $normalized;
            }
        }
        $s = preg_replace('/(\d{2,3})\s*[xх×*\/\-]\s*(\d{2,3})/u', '$1/$2', $s) ?? $s;
        $s = preg_replace('/[^\p{L}\p{N}\s\/.\-]/u', ' ', $s) ?? $s;
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
        return trim($s);
    }

    /**
     * @param array{name?: string, info?: string, description?: string, code?: string} $product
     * @param list<string> $sizes
     * @param list<string> $specValues
     */
    public static function buildSearchText(
        array $product,
        string $primaryCategoryName,
        array $sizes,
        array $specValues
    ): string {
        $parts = [
            (string) ($product['name'] ?? ''),
            (string) ($product['info'] ?? ''),
            (string) ($product['description'] ?? ''),
            (string) ($product['code'] ?? ''),
            $primaryCategoryName,
            ...$sizes,
            ...$specValues,
        ];
        return self::normalize(implode(' ', $parts));
    }

    public static function typoDistanceOk(string $a, string $b): bool
    {
        /** @var list<string> $aa */
        $aa = mb_str_split($a, 1, 'UTF-8');
        /** @var list<string> $bb */
        $bb = mb_str_split($b, 1, 'UTF-8');
        $aLen = count($aa);
        $bLen = count($bb);
        if (abs($aLen - $bLen) > 1) {
            return false;
        }
        $i = 0;
        $j = 0;
        $errors = 0;
        while ($i < $aLen && $j < $bLen) {
            if ($aa[$i] === $bb[$j]) {
                $i++;
                $j++;
                continue;
            }
            if (++$errors > 1) {
                return false;
            }
            if ($aLen > $bLen) {
                $i++;
            } elseif ($bLen > $aLen) {
                $j++;
            } else {
                $i++;
                $j++;
            }
        }
        return $errors + ($aLen - $i) + ($bLen - $j) <= 1;
    }

    /**
     * @param array{code: string, searchText: string} $product
     */
    public static function matches(array $product, string $q, bool $allowTypo = false): bool
    {
        $text = (string) $product['searchText'];
        $words = $text === '' ? [] : explode(' ', $text);
        $exactCode = self::normalize((string) $product['code']);
        if (self::normalize($q) === $exactCode) {
            return true;
        }
        foreach (self::terms($q) as $token) {
            $candidates = [$token, ...(self::SYNONYMS[$token] ?? [])];
            $direct = false;
            foreach ($candidates as $term) {
                if (str_contains($text, $term)) {
                    $direct = true;
                    break;
                }
            }
            if ($direct) {
                continue;
            }
            if (
                $allowTypo
                && mb_strlen($token, 'UTF-8') >= 5
                && self::typoAgainstWords($token, $words)
            ) {
                continue;
            }
            return false;
        }
        return true;
    }

    /**
     * @param list<array{code: string, searchText: string, slug?: string}> $products
     * @return array{items: list<array<string, mixed>>, approx: bool}
     */
    public static function search(array $products, string $q): array
    {
        $exact = [];
        foreach ($products as $product) {
            if (self::matches($product, $q, false)) {
                $exact[] = $product;
            }
        }
        if ($exact !== []) {
            return ['items' => $exact, 'approx' => false];
        }
        $approx = [];
        foreach ($products as $product) {
            if (self::matches($product, $q, true)) {
                $approx[] = $product;
            }
        }
        return ['items' => $approx, 'approx' => true];
    }

    /**
     * @param list<string> $allSizes
     * @return list<string>
     */
    public static function sizeQuery(string $q, array $allSizes): array
    {
        $n = self::normalize($q);
        $out = [];
        foreach ($allSizes as $size) {
            if (str_contains($n, $size)) {
                $out[] = $size;
            }
        }
        return $out;
    }

    /**
     * @param list<array{code: string, searchText: string}> $products
     * @return list<string>
     */
    public static function suggestions(array $products, string $q): array
    {
        $out = [];
        foreach (self::terms($q) as $t) {
            if (mb_strlen($t, 'UTF-8') < 3 || preg_match('/^\d/u', $t) === 1) {
                continue;
            }
            if (self::search($products, $t)['items'] === []) {
                continue;
            }
            if (!in_array($t, $out, true)) {
                $out[] = $t;
            }
            if (count($out) >= 3) {
                break;
            }
        }
        return $out;
    }

    /** @return list<string> */
    private static function terms(string $q): array
    {
        $parts = explode(' ', self::normalize($q));
        $out = [];
        foreach ($parts as $part) {
            if ($part !== '') {
                $out[] = $part;
            }
        }
        return $out;
    }

    /** @param list<string> $words */
    private static function typoAgainstWords(string $token, array $words): bool
    {
        foreach ($words as $w) {
            if (mb_strlen($w, 'UTF-8') >= 5 && self::typoDistanceOk($token, $w)) {
                return true;
            }
        }
        return false;
    }
}
