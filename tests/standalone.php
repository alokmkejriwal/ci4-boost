<?php

declare(strict_types=1);

/**
 * Standalone test runner: `php tests/standalone.php`
 *
 * Runs the same test classes PHPUnit runs, without needing Composer or PHPUnit
 * installed. Useful for a quick check on a machine (or shared host) that has
 * nothing but PHP, and for verifying the suite in environments where installing
 * dev dependencies isn't possible.
 *
 * CI uses real PHPUnit; this is a convenience, not a replacement.
 */

require __DIR__.'/bootstrap.php';

use CodeIgniterBoost\Boost\Tests\Support\ShimAssertions;

if (class_exists(\PHPUnit\Framework\TestCase::class)) {
    fwrite(STDERR, "PHPUnit is installed — run `vendor/bin/phpunit` instead for full reporting.\n\n");
}

$testFiles = glob(__DIR__.'/Unit/*Test.php') ?: [];
sort($testFiles);

foreach ($testFiles as $file) {
    require_once $file;
}

$totalTests      = 0;
$totalAssertions = 0;
$failures        = [];
$errors          = [];

foreach (get_declared_classes() as $class) {
    if (! str_starts_with($class, 'CodeIgniterBoost\\Boost\\Tests\\Unit\\')) {
        continue;
    }

    $reflection = new ReflectionClass($class);

    if ($reflection->isAbstract() || ! in_array(ShimAssertions::class, class_uses_recursive($class), true)) {
        continue;
    }

    $shortName = $reflection->getShortName();
    echo $shortName."\n";

    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (! str_starts_with($method->getName(), 'test')) {
            continue;
        }

        $totalTests++;
        $instance = new $class();

        // setUp / tearDown are protected, matching PHPUnit's signatures.
        // setAccessible() has been unnecessary since PHP 8.1 (and is deprecated
        // in 8.5), and this package requires 8.1+.
        $invoke = static function (object $target, string $name): void {
            if (method_exists($target, $name)) {
                (new ReflectionMethod($target, $name))->invoke($target);
            }
        };

        try {
            $invoke($instance, 'setUp');
            $method->invoke($instance);
        } catch (Throwable $e) {
            $errors[] = sprintf(
                '%s::%s threw %s: %s (%s:%d)',
                $shortName,
                $method->getName(),
                $e::class,
                $e->getMessage(),
                basename($e->getFile()),
                $e->getLine(),
            );
        } finally {
            try {
                $invoke($instance, 'tearDown');
            } catch (Throwable) {
                // Cleanup problems shouldn't mask the real result.
            }
        }

        $totalAssertions += $instance->shimAssertions;

        if ($instance->shimFailures !== []) {
            foreach ($instance->shimFailures as $failure) {
                $failures[] = sprintf('%s::%s — %s', $shortName, $method->getName(), $failure);
            }
            echo '  F  '.$method->getName()."\n";
        } elseif ($instance->shimAssertions === 0) {
            echo '  ?  '.$method->getName()." (no assertions)\n";
        } else {
            echo '  .  '.$method->getName()."\n";
        }
    }

    echo "\n";
}

echo str_repeat('-', 72)."\n";

if ($errors !== []) {
    echo "\nERRORS:\n";

    foreach ($errors as $error) {
        echo '  ! '.$error."\n";
    }
}

if ($failures !== []) {
    echo "\nFAILURES:\n";

    foreach ($failures as $failure) {
        echo '  x '.$failure."\n";
    }
}

printf(
    "\n%d test(s), %d assertion(s), %d failure(s), %d error(s)\n",
    $totalTests,
    $totalAssertions,
    count($failures),
    count($errors),
);

if ($failures === [] && $errors === []) {
    echo "\nOK\n";
    exit(0);
}

echo "\nFAILED\n";
exit(1);

/**
 * Local helper: class_uses_recursive isn't available without CodeIgniter or
 * Laravel loaded.
 */
function class_uses_recursive(string $class): array
{
    $traits = [];

    foreach (array_merge([$class => $class], class_parents($class) ?: []) as $c) {
        foreach (class_uses($c) ?: [] as $trait) {
            $traits[$trait] = $trait;

            foreach (class_uses($trait) ?: [] as $nested) {
                $traits[$nested] = $nested;
            }
        }
    }

    return array_values($traits);
}
