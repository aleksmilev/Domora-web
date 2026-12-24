<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Core\Config;
use App\Core\CronRunner;
use App\Core\Logger;
use App\Core\Mailer;
use App\Core\PageCache;
use App\Services\Ops\CacheMidnightPurge;
use App\Testing\TestCase;
use DateTimeImmutable;
use DateTimeZone;

final class CronRunnerTest extends TestCase
{
    private string $baseDir = '';

    private string $lockDir = '';

    private string $logDir = '';

    private string $mailDir = '';

    private string $cacheDir = '';

    public function setUp(): void
    {
        parent::setUp();
        $this->baseDir = sys_get_temp_dir() . '/domora-cron-' . bin2hex(random_bytes(4));
        $this->lockDir = $this->baseDir . '/storage';
        $this->logDir = $this->baseDir . '/logs';
        $this->mailDir = $this->baseDir . '/mail-root';
        $this->cacheDir = $this->baseDir . '/cache/pages';
        foreach ([$this->lockDir, $this->logDir, $this->mailDir . '/mail', $this->cacheDir] as $dir) {
            if (!mkdir($dir, 0755, true) && !is_dir($dir)) {
                $this->fail('Cannot create ' . $dir);
            }
        }

        Config::instance()->set('mail.transport', 'file');
        Config::instance()->set('mail.from', 'noreply@domora.example');
        Config::instance()->set('mail.from_name', 'Домора');
        Config::instance()->set('mail.alerts_to', 'alerts@domora.example');
    }

    public function tearDown(): void
    {
        if ($this->baseDir !== '' && is_dir($this->baseDir)) {
            $this->removeTree($this->baseDir);
        }
        parent::tearDown();
    }

    public function testSilentOnSuccess(): void
    {
        $runner = $this->runner();
        ob_start();
        $code = $runner->run('ok-job', static fn (): string => 'done');
        $out = ob_get_clean();
        $this->assertSame(0, $code);
        $this->assertSame('', $out);
    }

    public function testLockSkips(): void
    {
        $lockPath = $this->lockDir . '/cron-busy.lock';
        $fh = fopen($lockPath, 'c+');
        $this->assertTrue($fh !== false);
        $this->assertTrue(flock($fh, LOCK_EX | LOCK_NB));

        $called = false;
        $runner = $this->runner();
        $code = $runner->run('busy', static function () use (&$called): void {
            $called = true;
        });

        flock($fh, LOCK_UN);
        fclose($fh);

        $this->assertSame(0, $code);
        $this->assertFalse($called, 'job must not run when lock is held');
    }

    public function testFailureEmailsAndReturns1(): void
    {
        // Clear any leftover mail from prior assertions in this process.
        foreach (glob($this->mailDir . '/mail/*.eml') ?: [] as $old) {
            @unlink($old);
        }

        $stderrBuf = fopen('php://memory', 'r+');
        $this->assertTrue($stderrBuf !== false);
        $runner = $this->runnerWithStderr($stderrBuf);

        ob_start();
        $code = $runner->run('explode', static function (): void {
            throw new \RuntimeException('boom for cron');
        });
        $stdout = ob_get_clean();

        rewind($stderrBuf);
        $stderr = stream_get_contents($stderrBuf) ?: '';
        fclose($stderrBuf);

        $this->assertSame(1, $code);
        $this->assertSame('', $stdout);
        $this->assertTrue(trim($stderr) !== '', 'failure must print one line to STDERR');
        $this->assertFalse(str_contains($stderr, "\n\n"), 'exactly one STDERR line expected');

        $files = glob($this->mailDir . '/mail/*.eml') ?: [];
        $this->assertCount(1, $files);
        $raw = (string) file_get_contents($files[0]);
        $encoded = mb_encode_mimeheader('Грешка в планирана задача: explode', 'UTF-8', 'B');
        $this->assertTrue(
            str_contains($raw, 'Грешка в планирана задача: explode') || str_contains($raw, $encoded),
            'expected failure subject in .eml'
        );
    }

    public function testMidnightPurgeOncePerDay(): void
    {
        $marker = $this->baseDir . '/cache/last-purge-date';
        $sentinel = $this->cacheDir . '/sentinel.txt';

        $day1 = new Clock(new DateTimeImmutable('2026-12-24T12:00:00Z', new DateTimeZone('UTC')));
        $cache1 = new PageCache($this->cacheDir, $day1, 2000, true);
        file_put_contents($sentinel, 'keep-or-not');
        $job1 = new CacheMidnightPurge($cache1, $day1, $marker);

        $r1 = $job1->run();
        $this->assertTrue($r1['purged']);
        $this->assertFalse(is_file($sentinel), 'purgeAll must recreate the cache dir');

        file_put_contents($sentinel, 'still-here');
        $r2 = $job1->run();
        $this->assertFalse($r2['purged']);
        $this->assertTrue(is_file($sentinel), 'second run same Sofia day must not purge');

        $day2 = new Clock(new DateTimeImmutable('2026-12-25T01:00:00Z', new DateTimeZone('UTC')));
        $cache2 = new PageCache($this->cacheDir, $day2, 2000, true);
        $job2 = new CacheMidnightPurge($cache2, $day2, $marker);
        $r3 = $job2->run();
        $this->assertTrue($r3['purged']);
        $this->assertFalse(is_file($sentinel), 'new Sofia day must purge again');
    }

    private function runner(): CronRunner
    {
        $log = new Logger($this->logDir);
        $mailer = new Mailer(
            [
                'from' => 'noreply@domora.example',
                'from_name' => 'Домора',
                'transport' => 'file',
            ],
            $this->mailDir,
            $log,
        );
        return new CronRunner($this->lockDir, $log, $mailer, 'alerts@domora.example');
    }

    /** @param resource $stderr */
    private function runnerWithStderr($stderr): CronRunner
    {
        $log = new Logger($this->logDir);
        $mailer = new Mailer(
            [
                'from' => 'noreply@domora.example',
                'from_name' => 'Домора',
                'transport' => 'file',
            ],
            $this->mailDir,
            $log,
        );
        return new CronRunner($this->lockDir, $log, $mailer, 'alerts@domora.example', $stderr);
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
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
