<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Passwords;
use App\Core\ValidationException;
use App\Testing\TestCase;

final class PasswordsTest extends TestCase
{
    public function testValidateNew(): void
    {
        $this->assertThrows(
            ValidationException::class,
            static fn () => Passwords::validateNew('short', 'a@b.c'),
            'Паролата трябва да е поне 12 знака.'
        );

        $this->assertThrows(
            ValidationException::class,
            static fn () => Passwords::validateNew(str_repeat('x', 201), 'a@b.c'),
            'Паролата е твърде дълга.'
        );

        $this->assertThrows(
            ValidationException::class,
            static fn () => Passwords::validateNew('admin@example.test', 'admin@example.test'),
            'Паролата не може да съвпада с имейла.'
        );

        Passwords::validateNew('long-enough-password', 'admin@example.test');

        $hash = Passwords::hash('long-enough-password');
        $this->assertTrue(Passwords::verify('long-enough-password', $hash));
        $this->assertFalse(Passwords::verify('wrong-password', $hash));
        $this->assertFalse(Passwords::verify('anything', Passwords::DUMMY_HASH));
        $this->assertFalse(Passwords::verify('anything', Passwords::dummyHash()));
        $this->assertTrue(!Passwords::needsRehash(Passwords::dummyHash()), 'dummy hash must match the live algorithm');
        $this->assertTrue(Passwords::DUMMY_HASH !== '');
    }
}
