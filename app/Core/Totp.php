<?php
declare(strict_types=1);

namespace App\Core;

final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function base32Encode(string $data): string
    {
        if ($data === '') {
            return '';
        }
        $binary = '';
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $binary .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($binary, 5) as $chunk) {
            if (strlen($chunk) < 5) {
                $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            }
            $out .= self::ALPHABET[bindec($chunk)];
        }
        return $out;
    }

    public static function base32Decode(string $encoded): string
    {
        $encoded = strtoupper(str_replace([' ', '='], '', $encoded));
        if ($encoded === '') {
            return '';
        }
        $map = array_flip(str_split(self::ALPHABET));
        $binary = '';
        $len = strlen($encoded);
        for ($i = 0; $i < $len; $i++) {
            $ch = $encoded[$i];
            if (!isset($map[$ch])) {
                throw new \InvalidArgumentException('Invalid base32 character.');
            }
            $binary .= str_pad(decbin($map[$ch]), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($binary, 8) as $chunk) {
            if (strlen($chunk) < 8) {
                break;
            }
            $out .= chr(bindec($chunk));
        }
        return $out;
    }

    public static function code(string $secret, int $step): string
    {
        $key = self::base32Decode($secret);
        $counter = pack('N*', 0, $step);
        $hash = hash_hmac('sha1', $counter, $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $truncated = (
            ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff)
        );
        $otp = $truncated % 1_000_000;
        return str_pad((string) $otp, 6, '0', STR_PAD_LEFT);
    }

    public static function verify(
        string $secret,
        string $code,
        int $currentStep,
        ?int $lastUsedStep,
    ): ?int {
        $code = trim($code);
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return null;
        }
        for ($delta = -1; $delta <= 1; $delta++) {
            $step = $currentStep + $delta;
            if ($lastUsedStep !== null && $step <= $lastUsedStep) {
                continue;
            }
            $expected = self::code($secret, $step);
            if (hash_equals($expected, $code)) {
                return $step;
            }
        }
        return null;
    }

    public static function stepAt(int $unixTime): int
    {
        return intdiv($unixTime, 30);
    }

    public static function uri(string $secret, string $email, string $issuer = 'Домора'): string
    {
        $label = rawurlencode($issuer . ':' . $email);
        $query = http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => 6,
            'period' => 30,
        ], '', '&', PHP_QUERY_RFC3986);
        return 'otpauth://totp/' . $label . '?' . $query;
    }
}
