#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Tests\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $path = APP_ROOT . '/tests/' . $relative . '.php';
    if (is_file($path)) {
        require $path;
    }
});

use App\Testing\AssertionFailed;
use App\Testing\TestCase;

$filter = $argv[1] ?? null;
$root = APP_ROOT;
$testDir = $root . '/tests';

/** @var list<string> $files */
$files = [];
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($testDir, FilesystemIterator::SKIP_DOTS)
);
foreach ($iterator as $file) {
    /** @var SplFileInfo $file */
    if (!$file->isFile()) {
        continue;
    }
    $name = $file->getFilename();
    if (str_ends_with($name, 'Test.php')) {
        $files[] = $file->getPathname();
    }
}
sort($files);

/** @var list<array{class: class-string, method: string, file: string}> $tests */
$tests = [];

$skipIntegration = trim((string) config('db_test.name', '')) === '';
$dbName = trim((string) config('db.name', ''));
$dbTestName = trim((string) config('db_test.name', ''));
if (!$skipIntegration && $dbName !== '' && $dbName === $dbTestName) {
    fwrite(STDERR, "Refusing to run: db_test.name must differ from db.name.\n");
    exit(1);
}

foreach ($files as $path) {
    $before = get_declared_classes();
    require_once $path;
    $after = get_declared_classes();
    $new = array_diff($after, $before);

    foreach ($new as $class) {
        if (!is_subclass_of($class, TestCase::class)) {
            continue;
        }
        $ref = new ReflectionClass($class);
        if ($ref->isAbstract()) {
            continue;
        }
        foreach ($ref->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== $class) {
                continue;
            }
            $name = $method->getName();
            if (!str_starts_with($name, 'test')) {
                continue;
            }
            $label = $class . '::' . $name;
            if ($filter !== null && $filter !== '' && !str_contains($label, $filter)) {
                continue;
            }
            $tests[] = ['class' => $class, 'method' => $name, 'file' => $path];
        }
    }
}

// Integration tests each run inside a transaction on the shared test database. A second
// run (or a migrate/seed against it) at the same time makes them deadlock, so hold a
// server-wide named lock for the whole run. The lock is released when this process exits.
$hasIntegration = false;
foreach ($tests as $test) {
    if (str_contains($test['file'], DIRECTORY_SEPARATOR . 'Integration' . DIRECTORY_SEPARATOR)
        || str_contains($test['file'], '/Integration/')) {
        $hasIntegration = true;
        break;
    }
}
$suiteLockDb = null;
if ($hasIntegration && !$skipIntegration) {
    /** @var array<string, mixed> $lockCfg */
    $lockCfg = config('db_test');
    $suiteLockDb = new App\Core\Database($lockCfg);
    $lockName = 'test_suite:' . $dbTestName;
    if ((int) $suiteLockDb->scalar('SELECT GET_LOCK(:name, 0)', ['name' => $lockName]) !== 1) {
        fwrite(STDERR, "Another test run is using the test database '{$dbTestName}'. Wait for it to finish and try again.\n");
        exit(1);
    }
}

TestCase::resetAssertionCount();

$passed = 0;
$failed = 0;
$skipped = 0;
/** @var list<string> $failureLines */
$failureLines = [];

foreach ($tests as $test) {
    $isIntegration = str_contains($test['file'], DIRECTORY_SEPARATOR . 'Integration' . DIRECTORY_SEPARATOR)
        || str_contains($test['file'], '/Integration/');
    if ($isIntegration && $skipIntegration) {
        echo 'S';
        $skipped++;
        continue;
    }

    /** @var TestCase $instance */
    $instance = new $test['class']();
    $label = $test['class'] . '::' . $test['method'];

    try {
        $instance->setUp();
        try {
            $instance->{$test['method']}();
        } finally {
            $instance->tearDown();
        }
        echo '.';
        $passed++;
    } catch (AssertionFailed $e) {
        echo 'F';
        $failed++;
        $file = $e->getFile();
        $line = $e->getLine();
        foreach ($e->getTrace() as $frame) {
            if (($frame['file'] ?? '') === $test['file']) {
                $file = $frame['file'];
                $line = (int) ($frame['line'] ?? $line);
                break;
            }
        }
        $shortClass = substr($test['class'], strrpos($test['class'], '\\') + 1);
        $failureLines[] = "{$shortClass}::{$test['method']} — {$e->getMessage()} ({$file}:{$line})";
    } catch (Throwable $e) {
        echo 'F';
        $failed++;
        $shortClass = substr($test['class'], strrpos($test['class'], '\\') + 1);
        $failureLines[] = $shortClass . '::' . $test['method'] . ' — ' . $e::class . ': ' . $e->getMessage()
            . ' (' . $e->getFile() . ':' . $e->getLine() . ')';
    }
}

$total = $passed + $failed + $skipped;
$assertions = TestCase::assertionCount();

echo PHP_EOL;
foreach ($failureLines as $line) {
    echo $line . PHP_EOL;
}

if ($failed > 0) {
    echo "FAILURES! Tests: {$total}, Failures: {$failed}" . PHP_EOL;
    exit(1);
}

echo "OK ({$total} tests, {$assertions} assertions)" . PHP_EOL;
exit(0);
