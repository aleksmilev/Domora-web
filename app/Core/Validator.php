<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

final class Validator
{
    /** @var array<string, int> */
    public const LIMITS = [
        'product_name' => 220,
        'code' => 80,
        'info' => 500,
        'description' => 12000,
        'delivery_text' => 100,
        'spec_label' => 100,
        'spec_value' => 400,
        'category_name' => 100,
        'category_description' => 1200,
        'category_slug' => 80,
        'product_slug' => 120,
        'content_text' => 600,
        'content_long_text' => 12000,
        'alt_text' => 250,
        'order_name' => 120,
        'phone' => 35,
        'email' => 180,
        'city' => 120,
        'postal_code' => 20,
        'address' => 300,
        'notes' => 1000,
        'admin_note' => 2000,
        'shipment_reference' => 120,
    ];

    public static function text(
        mixed $v,
        string $label,
        int $max,
        string $field,
        bool $required = true,
    ): string {
        if (!is_string($v)) {
            throw new ValidationException('Невалидни данни.', $field);
        }

        $v = str_replace("\r\n", "\n", $v);
        // Strip ASCII controls except \n (0x0A) and \t (0x09).
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $v) ?? $v;
        $v = trim($v);

        if ($v === '') {
            if ($required) {
                throw new ValidationException('Попълнете „' . $label . '“.', $field);
            }
            return '';
        }

        if (mb_strlen($v, 'UTF-8') > $max) {
            throw new ValidationException('„' . $label . '“ е твърде дълго.', $field);
        }

        return $v;
    }

    public static function nonNegativeCents(mixed $v, string $label, string $field): int
    {
        if (!is_int($v) || $v < 0 || $v > 99_999_999) {
            throw new ValidationException(
                'Въведете валидна неотрицателна стойност за „' . $label . '“.',
                $field
            );
        }
        return $v;
    }

    public static function email(
        mixed $v,
        string $label,
        string $field,
        int $max = 180,
    ): string {
        $email = self::text($v, $label, $max, $field);
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException('Въведете валиден имейл адрес.', $field);
        }
        return $email;
    }

    public static function phone(mixed $v, string $field): string
    {
        $phone = self::text($v, 'Телефон', self::LIMITS['phone'], $field);
        if (
            preg_match('/^[+0-9 ()\/-]{6,35}$/', $phone) !== 1
            || preg_match_all('/\d/', $phone) < 6
        ) {
            throw new ValidationException('Въведете валиден телефонен номер.', $field);
        }
        return $phone;
    }

    /**
     * @param list<string>|array<int|string, string> $allowed
     */
    public static function oneOf(mixed $v, array $allowed, string $field): string
    {
        if (!is_string($v) && !is_int($v) && !is_float($v)) {
            throw new ValidationException('Невалидна стойност.', $field);
        }
        $value = (string) $v;
        $allowedList = array_map('strval', array_values($allowed));
        if (!in_array($value, $allowedList, true)) {
            throw new ValidationException('Невалидна стойност.', $field);
        }
        return $value;
    }

    public static function date(mixed $v, string $field, bool $required = false): ?string
    {
        if ($v === null || $v === '') {
            if ($required) {
                throw new ValidationException('Невалидна дата.', $field);
            }
            return null;
        }
        if (!is_string($v)) {
            throw new ValidationException('Невалидна дата.', $field);
        }
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        $errors = DateTimeImmutable::getLastErrors();
        if (
            $dt === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $dt->format('Y-m-d') !== $v
        ) {
            throw new ValidationException('Невалидна дата.', $field);
        }
        return $v;
    }

    public static function size(mixed $v): string
    {
        if (!is_string($v) && !is_int($v) && !is_float($v)) {
            throw new ValidationException('Размерът трябва да е във формат 160/200.', 'size');
        }
        $size = trim((string) $v);
        $size = preg_replace('/\s*[xх×]\s*/u', '/', $size) ?? $size;
        if (preg_match('/^\d{2,3}\/\d{2,3}$/', $size) !== 1) {
            throw new ValidationException('Размерът трябва да е във формат 160/200.', 'size');
        }
        return $size;
    }

    public static function slug(mixed $v, string $label, int $max = 80): string
    {
        $slug = self::text($v, $label, $max, 'slug');
        $slug = mb_strtolower($slug, 'UTF-8');
        if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug) !== 1) {
            throw new ValidationException(
                'Изберете уникален URL адрес с латински букви, цифри и тирета.',
                'slug'
            );
        }
        if (preg_match('/^\d{9}$/', $slug) === 1) {
            // Nine digits would be read as a public id in /product/ and /category/ URLs.
            throw new ValidationException('URL адресът не може да е точно 9 цифри.', 'slug');
        }
        return $slug;
    }
}
