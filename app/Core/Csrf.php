<?php
declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    private const SESSION_KEY = '_csrf';

    public static function token(Session $s): string
    {
        $existing = $s->get(self::SESSION_KEY);
        if (is_string($existing) && preg_match('/^[0-9a-f]{64}$/', $existing) === 1) {
            return $existing;
        }
        $token = bin2hex(random_bytes(32));
        $s->set(self::SESSION_KEY, $token);
        return $token;
    }

    public static function check(Session $s, ?string $given): bool
    {
        if ($given === null || $given === '') {
            return false;
        }
        $expected = $s->get(self::SESSION_KEY);
        if (!is_string($expected) || $expected === '') {
            return false;
        }
        return hash_equals($expected, $given);
    }
}
