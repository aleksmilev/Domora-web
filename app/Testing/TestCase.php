<?php
declare(strict_types=1);

namespace App\Testing;

abstract class TestCase
{
    private static int $assertionCount = 0;

    public static function resetAssertionCount(): void
    {
        self::$assertionCount = 0;
    }

    public static function assertionCount(): int
    {
        return self::$assertionCount;
    }

    protected function tick(): void
    {
        self::$assertionCount++;
    }

    public function setUp(): void
    {
    }

    public function tearDown(): void
    {
    }

    public function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
    {
        $this->tick();
        if ($expected !== $actual) {
            $prefix = $msg !== '' ? $msg . ' — ' : '';
            throw new AssertionFailed(
                $prefix . 'Failed asserting that ' . self::export($actual)
                . ' is identical to ' . self::export($expected) . '.'
            );
        }
    }

    public function assertEquals(mixed $expected, mixed $actual, string $msg = ''): void
    {
        $this->tick();
        if ($expected != $actual) { // intentionally loose
            $prefix = $msg !== '' ? $msg . ' — ' : '';
            throw new AssertionFailed(
                $prefix . 'Failed asserting that ' . self::export($actual)
                . ' equals ' . self::export($expected) . '.'
            );
        }
    }

    public function assertTrue(mixed $actual, string $msg = ''): void
    {
        $this->tick();
        if ($actual !== true) {
            throw new AssertionFailed($msg !== '' ? $msg : 'Failed asserting true.');
        }
    }

    public function assertFalse(mixed $actual, string $msg = ''): void
    {
        $this->tick();
        if ($actual !== false) {
            throw new AssertionFailed($msg !== '' ? $msg : 'Failed asserting false.');
        }
    }

    public function assertNull(mixed $actual, string $msg = ''): void
    {
        $this->tick();
        if ($actual !== null) {
            throw new AssertionFailed($msg !== '' ? $msg : 'Failed asserting null.');
        }
    }

    public function assertCount(int $n, array|\Countable $x, string $msg = ''): void
    {
        $this->tick();
        $actual = count($x);
        if ($actual !== $n) {
            $prefix = $msg !== '' ? $msg . ' — ' : '';
            throw new AssertionFailed($prefix . "Failed asserting count {$actual} matches expected {$n}.");
        }
    }

    public function assertContains(mixed $needle, array $haystack, string $msg = ''): void
    {
        $this->tick();
        if (!in_array($needle, $haystack, true)) {
            $prefix = $msg !== '' ? $msg . ' — ' : '';
            throw new AssertionFailed(
                $prefix . 'Failed asserting that ' . self::export($haystack)
                . ' contains ' . self::export($needle) . '.'
            );
        }
    }

    public function assertStringContains(string $needle, string $haystack, string $msg = ''): void
    {
        $this->tick();
        if (!str_contains($haystack, $needle)) {
            $prefix = $msg !== '' ? $msg . ' — ' : '';
            throw new AssertionFailed(
                $prefix . "Failed asserting that '{$haystack}' contains '{$needle}'."
            );
        }
    }

    public function assertStringNotContains(string $needle, string $haystack, string $msg = ''): void
    {
        $this->tick();
        if (str_contains($haystack, $needle)) {
            $prefix = $msg !== '' ? $msg . ' — ' : '';
            throw new AssertionFailed(
                $prefix . "Failed asserting that '{$haystack}' does not contain '{$needle}'."
            );
        }
    }

    public function assertMatches(string $regex, string $s, string $msg = ''): void
    {
        $this->tick();
        if (preg_match($regex, $s) !== 1) {
            $prefix = $msg !== '' ? $msg . ' — ' : '';
            throw new AssertionFailed(
                $prefix . "Failed asserting that '{$s}' matches {$regex}."
            );
        }
    }

    public function assertThrows(string $class, callable $fn, ?string $messageContains = null): \Throwable
    {
        $this->tick();
        try {
            $fn();
        } catch (\Throwable $e) {
            if (!$e instanceof $class) {
                throw new AssertionFailed(
                    'Failed asserting that exception of type ' . $class
                    . ' is thrown; got ' . $e::class . ': ' . $e->getMessage()
                );
            }
            if ($messageContains !== null && !str_contains($e->getMessage(), $messageContains)) {
                throw new AssertionFailed(
                    "Failed asserting that exception message '{$e->getMessage()}' contains '{$messageContains}'."
                );
            }
            return $e;
        }
        throw new AssertionFailed("Failed asserting that exception of type {$class} is thrown.");
    }

    public function fail(string $msg): never
    {
        $this->tick();
        throw new AssertionFailed($msg);
    }

    private static function export(mixed $value): string
    {
        return var_export($value, true);
    }
}
