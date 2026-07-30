<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Tests\Support;

/**
 * Base test case.
 *
 * Extends PHPUnit's TestCase when PHPUnit is available, and a tiny compatible
 * shim otherwise, so the suite runs both in CI and standalone.
 */
if (class_exists(\PHPUnit\Framework\TestCase::class)) {
    abstract class TestCase extends \PHPUnit\Framework\TestCase
    {
        use TempFiles;
    }
} else {
    abstract class TestCase
    {
        use TempFiles;
        use ShimAssertions;
    }
}
