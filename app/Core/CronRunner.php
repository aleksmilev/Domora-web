<?php
declare(strict_types=1);

namespace App\Core;

final class CronRunner
{
    /** @param resource|null $stderr */
    public function __construct(
        private string $lockDir,
        private Logger $log,
        private Mailer $mailer,
        private string $alertsTo,
        private $stderr = null,
    ) {
        $this->lockDir = rtrim($lockDir, '/');
        if ($this->stderr === null) {
            $this->stderr = STDERR;
        }
    }

    public function run(string $name, callable $job): int
    {
        if (!is_dir($this->lockDir) && !@mkdir($this->lockDir, 0750, true) && !is_dir($this->lockDir)) {
            $this->fail($name, new \RuntimeException('Cannot create cron lock directory.'));
            return 1;
        }

        $lockPath = $this->lockDir . '/cron-' . $name . '.lock';
        $fh = @fopen($lockPath, 'c+b');
        if ($fh === false) {
            $this->fail($name, new \RuntimeException('Cannot open cron lock file.'));
            return 1;
        }

        if (!flock($fh, LOCK_EX | LOCK_NB)) {
            fclose($fh);
            $this->log->info('cron skipped: locked', ['job' => $name]);
            return 0;
        }

        $started = hrtime(true);
        try {
            $result = $job();
            $ms = (int) round((hrtime(true) - $started) / 1_000_000);
            $this->log->info('cron ok', [
                'job' => $name,
                'ms' => $ms,
                'result' => $result,
            ]);
            return 0;
        } catch (\Throwable $e) {
            $this->fail($name, $e);
            return 1;
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private function fail(string $name, \Throwable $e): void
    {
        $this->log->error('cron failed', [
            'job' => $name,
            'class' => $e::class,
            'message' => $e->getMessage(),
        ]);

        $sofia = (new Clock())->now()
            ->setTimezone(new \DateTimeZone('Europe/Sofia'))
            ->format('Y-m-d H:i:s');

        $view = new View(APP_ROOT . '/app/Views');
        $body = $view->render('emails/cron-failure.txt', [
            'job' => $name,
            'sofiaTime' => $sofia,
            'class' => $e::class,
            'message' => $e->getMessage(),
        ]);

        $subject = 'Грешка в планирана задача: ' . $name;
        try {
            $this->mailer->send($this->alertsTo, $subject, $body);
        } catch (\Throwable $mailError) {
            $this->log->error('cron failure email failed', [
                'job' => $name,
                'class' => $mailError::class,
                'message' => $mailError->getMessage(),
            ]);
        }

        fwrite($this->stderr, 'cron failed: ' . $name . ' — ' . $e->getMessage() . "\n");
    }
}
