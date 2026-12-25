<?php
declare(strict_types=1);

namespace App\Services;

final class Slugger
{
    /** Bulgarian official Streamlined System (lowercase forms). */
    private const MAP = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e',
        'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l',
        'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's',
        'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'ts', 'ч' => 'ch',
        'ш' => 'sh', 'щ' => 'sht', 'ъ' => 'a', 'ь' => 'y', 'ю' => 'yu', 'я' => 'ya',
    ];

    private const IA_MARK = "\u{E000}"; // private-use marker for word-final ия → ia

    public static function slugify(string $text, int $max = 80): string
    {
        $text = mb_strtolower($text, 'UTF-8');

        // Word-final ия → ia (Streamlined System). Keep …ция as i+ya (функция → funktsiya).
        $text = preg_replace('/(?<!ц)ия(?!\p{L})/u', self::IA_MARK, $text) ?? $text;

        $out = '';
        $len = mb_strlen($text, 'UTF-8');
        for ($i = 0; $i < $len; $i++) {
            $ch = mb_substr($text, $i, 1, 'UTF-8');
            if ($ch === self::IA_MARK) {
                $out .= 'ia';
                continue;
            }
            $out .= self::MAP[$ch] ?? $ch;
        }

        $out = preg_replace('/[^a-z0-9]+/', '-', $out) ?? $out;
        $out = trim($out, '-');
        if (strlen($out) > $max) {
            $out = rtrim(substr($out, 0, $max), '-');
        }

        return $out;
    }

    /**
     * @param callable(string): bool $exists
     */
    public static function unique(string $base, callable $exists, int $max = 80): string
    {
        $base = self::slugify($base, $max);
        if ($base === '' || preg_match('/^\d{9}$/', $base) === 1) {
            $base = 'item' . ($base === '' ? '' : '-' . $base);
        }
        if (!$exists($base)) {
            return $base;
        }

        $n = 2;
        while (true) {
            $suffix = '-' . $n;
            $keep = $max - strlen($suffix);
            if ($keep < 1) {
                $keep = 1;
            }
            $candidate = rtrim(substr($base, 0, $keep), '-') . $suffix;
            if (!$exists($candidate)) {
                return $candidate;
            }
            $n++;
        }
    }
}
