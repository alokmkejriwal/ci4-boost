<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Tests\Support;

/**
 * Minimal stand-in for CodeIgniter\Config\BaseConfig, aliased into place by
 * tests/bootstrap.php when the real framework isn't installed. The real class
 * layers .env overrides on top of public properties; nothing in this package's
 * unit tests depends on that behaviour.
 */
class StubBaseConfig
{
}
