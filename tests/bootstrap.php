<?php

declare(strict_types=1);

/**
 * Test bootstrap.
 *
 * Works in two modes:
 *
 *  1. Under Composer + PHPUnit (CI, contributors): the real autoloader and the
 *     real CodeIgniter framework classes are used.
 *  2. Standalone (`php tests/standalone.php`): no Composer, no PHPUnit. A
 *     minimal PSR-4 autoloader and just enough CodeIgniter surface is defined
 *     so the suite still runs anywhere PHP does.
 *
 * The same test files run in both modes, so there is exactly one suite to keep
 * honest rather than two that can drift apart.
 */

$root = dirname(__DIR__);

// ---------------------------------------------------------------------------
// Autoloading
// ---------------------------------------------------------------------------

if (is_file($root.'/vendor/autoload.php')) {
    require $root.'/vendor/autoload.php';
} else {
    spl_autoload_register(static function (string $class) use ($root): void {
        foreach ([
            'CodeIgniterBoost\\Boost\\Tests\\' => $root.'/tests/',
            'CodeIgniterBoost\\Boost\\'        => $root.'/src/',
        ] as $prefix => $dir) {
            if (! str_starts_with($class, $prefix)) {
                continue;
            }

            $relative = substr($class, strlen($prefix));
            $file     = $dir.str_replace('\\', '/', $relative).'.php';

            if (is_file($file)) {
                require $file;

                return;
            }
        }
    });
}

// ---------------------------------------------------------------------------
// Path constants the package reads
// ---------------------------------------------------------------------------

$fixtureRoot = sys_get_temp_dir().'/ci4-boost-tests';

if (! is_dir($fixtureRoot)) {
    mkdir($fixtureRoot, 0777, true);
}

foreach ([
    'ROOTPATH'  => $fixtureRoot.'/',
    'APPPATH'   => $fixtureRoot.'/app/',
    'WRITEPATH' => $fixtureRoot.'/writable/',
] as $constant => $value) {
    if (! defined($constant)) {
        define($constant, $value);
    }
}

if (! defined('APP_NAMESPACE')) {
    define('APP_NAMESPACE', 'App');
}

// ---------------------------------------------------------------------------
// Minimal CodeIgniter surface (only when the real framework is absent)
// ---------------------------------------------------------------------------

if (! class_exists(\CodeIgniter\Config\BaseConfig::class)) {
    /**
     * Stand-in for CodeIgniter's config base class. The real one reads .env
     * overrides; for tests, plain public properties are enough.
     */
    class_alias(
        \CodeIgniterBoost\Boost\Tests\Support\StubBaseConfig::class,
        \CodeIgniter\Config\BaseConfig::class
    );

    // Simulated framework helpers (config(), service(), db_connect(), ...) so
    // the framework-dependent tools can be exercised. No-op when the real
    // framework is installed.
    require __DIR__.'/Support/FakeCodeIgniter.php';
}
