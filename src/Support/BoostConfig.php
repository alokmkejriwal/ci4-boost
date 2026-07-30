<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Support;

use CodeIgniterBoost\Boost\Config\Boost as PackageBoostConfig;
use Throwable;

/**
 * Resolves the effective Boost config.
 *
 * Everything in this package must keep working before `boost:install` has ever
 * published app/Config/Boost.php, so this falls back to the package defaults
 * rather than assuming the app-side class exists.
 */
class BoostConfig
{
    protected static ?PackageBoostConfig $resolved = null;

    public static function get(): PackageBoostConfig
    {
        if (self::$resolved instanceof PackageBoostConfig) {
            return self::$resolved;
        }

        return self::$resolved = self::resolve();
    }

    protected static function resolve(): PackageBoostConfig
    {
        if (class_exists('Config\\Boost') && function_exists('config')) {
            try {
                $config = config('Boost');

                // Only trust it if it really is our config contract; an
                // unrelated Config\Boost in the app would otherwise break
                // every property access downstream.
                if ($config instanceof PackageBoostConfig) {
                    return $config;
                }
            } catch (Throwable) {
                // Fall through to defaults.
            }
        }

        return new PackageBoostConfig();
    }

    /**
     * Test seam: force a specific config instance.
     */
    public static function set(?PackageBoostConfig $config): void
    {
        self::$resolved = $config;
    }

    public static function reset(): void
    {
        self::$resolved = null;
    }
}
