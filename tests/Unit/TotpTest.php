<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Totp;
use App\Testing\TestCase;

final class TotpTest extends TestCase
{
    public function testRfc6238Vector(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');

        $this->assertSame('287082', Totp::code($secret, Totp::stepAt(59)));
        $this->assertSame('081804', Totp::code($secret, Totp::stepAt(1111111109)));
        $this->assertSame('005924', Totp::code($secret, Totp::stepAt(1234567890)));
        $this->assertSame('279037', Totp::code($secret, Totp::stepAt(2000000000)));
    }

    public function testDriftWindow(): void
    {
        $secret = Totp::generateSecret();
        $current = 1_000_000;

        $this->assertSame(
            $current - 1,
            Totp::verify($secret, Totp::code($secret, $current - 1), $current, null)
        );
        $this->assertSame(
            $current + 1,
            Totp::verify($secret, Totp::code($secret, $current + 1), $current, null)
        );
        $this->assertNull(
            Totp::verify($secret, Totp::code($secret, $current + 2), $current, null)
        );
    }

    public function testReuseRejected(): void
    {
        $secret = Totp::generateSecret();
        $current = 1_000_000;
        $code = Totp::code($secret, $current);

        $this->assertNull(Totp::verify($secret, $code, $current, $current));
    }

    public function testBase32RoundTrip(): void
    {
        $bytes = random_bytes(20);
        $encoded = Totp::base32Encode($bytes);
        $this->assertSame(32, strlen($encoded));
        $this->assertFalse(str_contains($encoded, '='));
        $this->assertSame($bytes, Totp::base32Decode($encoded));
        $this->assertSame($bytes, Totp::base32Decode(strtolower($encoded) . ' '));
    }
}
