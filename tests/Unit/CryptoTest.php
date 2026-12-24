<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Crypto;
use App\Testing\TestCase;

final class CryptoTest extends TestCase
{
    public function testRoundTrip(): void
    {
        $key = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $crypto = new Crypto($key);
        $plain = 'JBSWY3DPEHPK3PXP';

        $blob = $crypto->encrypt($plain);
        $this->assertTrue(strlen($blob) > SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $this->assertSame($plain, $crypto->decrypt($blob));
    }

    public function testTamperFails(): void
    {
        $key = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $crypto = new Crypto($key);
        $blob = $crypto->encrypt('secret-value');

        $tampered = $blob;
        $tampered[strlen($tampered) - 1] = $tampered[strlen($tampered) - 1] === "\0" ? "\1" : "\0";

        $this->assertThrows(\RuntimeException::class, static function () use ($crypto, $tampered): void {
            $crypto->decrypt($tampered);
        }, 'Decryption failed');
    }
}
