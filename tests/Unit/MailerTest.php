<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Logger;
use App\Core\Mailer;
use App\Testing\TestCase;
use InvalidArgumentException;

final class MailerTest extends TestCase
{
    private string $dir = '';

    public function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/domora-mail-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/mail', 0755, true);
        mkdir($this->dir . '/logs', 0755, true);
    }

    public function tearDown(): void
    {
        if ($this->dir !== '' && is_dir($this->dir)) {
            $this->removeTree($this->dir);
        }
        parent::tearDown();
    }

    public function testHeaderInjectionRejected(): void
    {
        $mailer = $this->mailer();
        $this->assertThrows(
            InvalidArgumentException::class,
            static fn () => $mailer->send("a@b.c\r\nBcc: x@y.z", 'Тема', 'тяло')
        );
        $this->assertThrows(
            InvalidArgumentException::class,
            static fn () => $mailer->send('ok@example.com', "Тема\nBcc: x@y.z", 'тяло')
        );
    }

    public function testDisabledMailDoesNotSendWithMailTransport(): void
    {
        $mailer = new Mailer(
            ['from' => 'noreply@domora.example', 'from_name' => 'Домора', 'transport' => 'mail', 'enabled' => false],
            $this->dir,
            new Logger($this->dir . '/logs')
        );
        $this->assertFalse($mailer->send('customer@example.com', 'Тема', 'тяло'));
        $this->assertCount(0, glob($this->dir . '/mail/*.eml') ?: []);
    }

    public function testFileTransportWritesEncodedMessage(): void
    {
        $mailer = $this->mailer();
        $this->assertTrue($mailer->send('customer@example.com', 'Поръчка #1234567 – Домора', "Здравейте,\nред 2"));

        $files = glob($this->dir . '/mail/*.eml') ?: [];
        $this->assertCount(1, $files);
        $raw = (string) file_get_contents($files[0]);
        $this->assertStringContains('Content-Transfer-Encoding: base64', $raw);
        $this->assertStringContains('=?UTF-8?B?', $raw);
    }

    private function mailer(): Mailer
    {
        return new Mailer(
            [
                'from' => 'noreply@domora.example',
                'from_name' => 'Домора',
                'transport' => 'file',
            ],
            $this->dir,
            new Logger($this->dir . '/logs')
        );
    }

    private function removeTree(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->removeTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
