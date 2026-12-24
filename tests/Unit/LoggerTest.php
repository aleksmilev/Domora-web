<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Logger;
use App\Testing\TestCase;

final class LoggerTest extends TestCase
{
    private string $dir;

    public function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/domora-log-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0750, true);
    }

    public function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    public function testRedactsPersonalData(): void
    {
        $logger = new Logger($this->dir);
        $logger->setRequestId('abcd1234');
        $logger->info('x', ['email' => 'a@b.c']);

        $files = glob($this->dir . '/app-*.log');
        $this->assertCount(1, $files ?: []);
        $line = (string) file_get_contents($files[0]);
        $this->assertStringContains('[redacted]', $line);
        $this->assertStringNotContains('a@b.c', $line);
    }
}
