<?php
declare(strict_types=1);

namespace App\Core;

final class Passwords
{
    /** Valid bcrypt hash of a random string — equalises timing when the email does not exist. */
    public const DUMMY_HASH = '$2y$12$4H.iCvYXcD36e.vq1S1wbuP5UwXEjMdYDM9yCIe3OC8Iom5LekY8.';

    /** Same, for hosts where real hashes are Argon2id (so unknown emails cost the same time). */
    public const DUMMY_HASH_ARGON2ID = '$argon2id$v=19$m=65536,t=4,p=1$TGN6dnNndlBtTmQwQXZWLg$lcvKpwRGomRno3B7RZOmExMPRu7ted5T+TRGiiSnUXY';

    /** Hash to verify against when the account does not exist; uses the same algorithm as real hashes. */
    public static function dummyHash(): string
    {
        return self::algo() === PASSWORD_BCRYPT ? self::DUMMY_HASH : self::DUMMY_HASH_ARGON2ID;
    }

    public static function hash(string $plain): string
    {
        $hash = password_hash($plain, self::algo(), self::options());
        if (!is_string($hash) || $hash === '') {
            throw new \RuntimeException('password_hash failed.');
        }
        return $hash;
    }

    public static function verify(string $plain, string $hash): bool
    {
        return password_verify($plain, $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, self::algo(), self::options());
    }

    public static function validateNew(string $plain, string $email): void
    {
        $len = mb_strlen($plain, 'UTF-8');
        if ($len < 12) {
            throw new ValidationException('Паролата трябва да е поне 12 знака.');
        }
        if ($len > 200) {
            throw new ValidationException('Паролата е твърде дълга.');
        }
        if (strcasecmp($plain, $email) === 0) {
            throw new ValidationException('Паролата не може да съвпада с имейла.');
        }
    }

    private static function algo(): string|int
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return PASSWORD_ARGON2ID;
        }
        return PASSWORD_BCRYPT;
    }

    /** @return array<string, mixed> */
    private static function options(): array
    {
        if (defined('PASSWORD_ARGON2ID') && self::algo() === PASSWORD_ARGON2ID) {
            return [];
        }
        return ['cost' => 12];
    }
}
