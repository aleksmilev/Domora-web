<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\ValidationException;
use App\Core\Validator;
use App\Testing\TestCase;

final class ValidatorTest extends TestCase
{
    public function testTrimsAndRequires(): void
    {
        $this->assertThrows(
            ValidationException::class,
            static fn () => Validator::text('  ', 'Име', 220, 'name'),
            'Попълнете „Име“.'
        );
    }

    public function testMultibyteLength(): void
    {
        $ok = str_repeat('я', 220);
        $this->assertSame($ok, Validator::text($ok, 'Име', 220, 'name'));

        $this->assertThrows(
            ValidationException::class,
            static fn () => Validator::text(str_repeat('я', 221), 'Име', 220, 'name'),
            '„Име“ е твърде дълго.'
        );
    }

    public function testControlCharsStripped(): void
    {
        $this->assertSame('ab', Validator::text("a\x00b", 'Име', 220, 'name'));
        $this->assertSame("a\nb\tc", Validator::text("a\r\nb\tc", 'Име', 220, 'name'));
    }

    public function testSizeNormalises(): void
    {
        $this->assertSame('160/200', Validator::size('160 х 200'));
        $this->assertThrows(
            ValidationException::class,
            static fn () => Validator::size('1600/200'),
            'Размерът трябва да е във формат 160/200.'
        );
    }

    public function testSlugRule(): void
    {
        $this->assertSame('office', Validator::slug('Office', 'URL адрес'));
        $this->assertThrows(
            ValidationException::class,
            static fn () => Validator::slug('office--x', 'URL адрес'),
            'Изберете уникален URL адрес с латински букви, цифри и тирета.'
        );
    }

    public function testPhone(): void
    {
        $this->assertSame('+359 88 123 4567', Validator::phone('+359 88 123 4567', 'phone'));
        $this->assertThrows(
            ValidationException::class,
            static fn () => Validator::phone('abc', 'phone'),
            'Въведете валиден телефонен номер.'
        );
    }

    public function testEmail(): void
    {
        $this->assertSame('a@b.bg', Validator::email(' a@b.bg ', 'Имейл', 'email'));
        $this->assertThrows(
            ValidationException::class,
            static fn () => Validator::email('not-an-email', 'Имейл', 'email'),
            'Въведете валиден имейл адрес.'
        );
    }

    public function testLimitsTablePresent(): void
    {
        $this->assertSame(220, Validator::LIMITS['product_name']);
        $this->assertSame(180, Validator::LIMITS['email']);
        $this->assertSame(35, Validator::LIMITS['phone']);
    }
}
