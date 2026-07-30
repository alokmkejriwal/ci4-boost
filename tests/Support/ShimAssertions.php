<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Tests\Support;

/**
 * The subset of PHPUnit's assertion API this suite uses, for standalone runs
 * where PHPUnit isn't installed. Signatures match PHPUnit's so test files are
 * portable between the two modes without modification.
 */
trait ShimAssertions
{
    /**
     * @var list<string>
     */
    public array $shimFailures = [];

    public int $shimAssertions = 0;

    protected function recordFailure(string $message): void
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 4);
        $frame = $trace[2] ?? $trace[1] ?? [];

        $this->shimFailures[] = sprintf(
            '%s (line %s)',
            $message,
            $frame['line'] ?? '?',
        );
    }

    protected function pass(): void
    {
        $this->shimAssertions++;
    }

    public static function export(mixed $value): string
    {
        if (is_string($value)) {
            return "'".(strlen($value) > 300 ? substr($value, 0, 300).'…' : $value)."'";
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if ($value === null) {
            return 'null';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        $json = json_encode($value);

        return $json === false ? get_debug_type($value) : (strlen($json) > 300 ? substr($json, 0, 300).'…' : $json);
    }

    public function assertTrue(mixed $condition, string $message = ''): void
    {
        $condition === true
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : 'Expected true, got '.self::export($condition));
    }

    public function assertFalse(mixed $condition, string $message = ''): void
    {
        $condition === false
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : 'Expected false, got '.self::export($condition));
    }

    public function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $expected === $actual
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : sprintf(
                'Expected %s, got %s',
                self::export($expected),
                self::export($actual),
            ));
    }

    public function assertNotSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $expected !== $actual
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : 'Expected values to differ, both '.self::export($actual));
    }

    public function assertEquals(mixed $expected, mixed $actual, string $message = ''): void
    {
        $expected == $actual
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : sprintf(
                'Expected %s, got %s',
                self::export($expected),
                self::export($actual),
            ));
    }

    public function assertNull(mixed $actual, string $message = ''): void
    {
        $actual === null
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : 'Expected null, got '.self::export($actual));
    }

    public function assertNotNull(mixed $actual, string $message = ''): void
    {
        $actual !== null
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : 'Expected not null');
    }

    public function assertIsArray(mixed $actual, string $message = ''): void
    {
        is_array($actual)
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : 'Expected array, got '.get_debug_type($actual));
    }

    public function assertIsString(mixed $actual, string $message = ''): void
    {
        is_string($actual)
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : 'Expected string, got '.get_debug_type($actual));
    }

    public function assertIsBool(mixed $actual, string $message = ''): void
    {
        is_bool($actual)
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : 'Expected bool, got '.get_debug_type($actual));
    }

    public function assertCount(int $expected, mixed $haystack, string $message = ''): void
    {
        $actual = is_countable($haystack) ? count($haystack) : -1;

        $actual === $expected
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : "Expected count {$expected}, got {$actual}");
    }

    public function assertArrayHasKey(mixed $key, array $array, string $message = ''): void
    {
        array_key_exists($key, $array)
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : "Expected key '{$key}'; have: ".implode(', ', array_map('strval', array_keys($array))));
    }

    public function assertArrayNotHasKey(mixed $key, array $array, string $message = ''): void
    {
        ! array_key_exists($key, $array)
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : "Did not expect key '{$key}'");
    }

    public function assertStringContainsString(string $needle, string $haystack, string $message = ''): void
    {
        str_contains($haystack, $needle)
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : "Expected to find '{$needle}' in ".self::export($haystack));
    }

    public function assertStringNotContainsString(string $needle, string $haystack, string $message = ''): void
    {
        ! str_contains($haystack, $needle)
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : "Did not expect to find '{$needle}' in ".self::export($haystack));
    }

    public function assertContains(mixed $needle, iterable $haystack, string $message = ''): void
    {
        $found = false;

        foreach ($haystack as $item) {
            if ($item === $needle) {
                $found = true;
                break;
            }
        }

        $found
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : 'Expected to find '.self::export($needle));
    }

    public function assertNotContains(mixed $needle, iterable $haystack, string $message = ''): void
    {
        foreach ($haystack as $item) {
            if ($item === $needle) {
                $this->recordFailure($message !== '' ? $message : 'Did not expect to find '.self::export($needle));

                return;
            }
        }

        $this->pass();
    }

    public function assertInstanceOf(string $expected, mixed $actual, string $message = ''): void
    {
        $actual instanceof $expected
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : 'Expected instance of '.$expected.', got '.get_debug_type($actual));
    }

    public function assertFileExists(string $path, string $message = ''): void
    {
        is_file($path)
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : "Expected file to exist: {$path}");
    }

    public function assertGreaterThan(mixed $expected, mixed $actual, string $message = ''): void
    {
        $actual > $expected
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : sprintf(
                'Expected greater than %s, got %s',
                self::export($expected),
                self::export($actual),
            ));
    }

    public function assertGreaterThanOrEqual(mixed $expected, mixed $actual, string $message = ''): void
    {
        $actual >= $expected
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : sprintf(
                'Expected greater than or equal to %s, got %s',
                self::export($expected),
                self::export($actual),
            ));
    }

    public function assertLessThanOrEqual(mixed $expected, mixed $actual, string $message = ''): void
    {
        $actual <= $expected
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : sprintf(
                'Expected less than or equal to %s, got %s',
                self::export($expected),
                self::export($actual),
            ));
    }

    public function assertNotEmpty(mixed $actual, string $message = ''): void
    {
        ! empty($actual)
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : 'Expected a non-empty value, got '.self::export($actual));
    }

    public function assertStringStartsWith(string $prefix, string $actual, string $message = ''): void
    {
        str_starts_with($actual, $prefix)
            ? $this->pass()
            : $this->recordFailure($message !== '' ? $message : "Expected '{$actual}' to start with '{$prefix}'");
    }
}
