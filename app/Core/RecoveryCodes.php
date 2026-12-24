<?php
declare(strict_types=1);

namespace App\Core;

final class RecoveryCodes
{
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /**
     * @return array{plain: list<string>, hashes: list<string>}
     */
    public static function generate(): array
    {
        $plain = [];
        $hashes = [];
        for ($i = 0; $i < 10; $i++) {
            $code = self::randomChunk(4) . '-' . self::randomChunk(4);
            $plain[] = $code;
            $hashes[] = Passwords::hash($code);
        }
        return ['plain' => $plain, 'hashes' => $hashes];
    }

    /**
     * @param list<string> $hashes
     * @return list<string>|null
     */
    public static function consume(string $given, array $hashes): ?array
    {
        $normalized = strtolower(str_replace(' ', '', $given));
        foreach ($hashes as $i => $hash) {
            if (Passwords::verify($normalized, $hash)) {
                $remaining = $hashes;
                unset($remaining[$i]);
                return array_values($remaining);
            }
        }
        return null;
    }

    private static function randomChunk(int $len): string
    {
        $alphabet = self::ALPHABET;
        $max = strlen($alphabet) - 1;
        $out = '';
        for ($i = 0; $i < $len; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }
        return $out;
    }
}
