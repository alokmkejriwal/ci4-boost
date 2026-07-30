<?php

declare(strict_types=1);

/**
 * PHPStan-only bootstrap.
 *
 * `spark`'s CLI runner always has EXIT_SUCCESS/EXIT_ERROR (and friends)
 * defined by the time a command runs, via app/Config/Constants.php — a file
 * every real CodeIgniter 4 application ships (from the app-starter), but
 * which is not part of the bare codeigniter4/framework Composer package this
 * library depends on. Static analysis of this library in isolation therefore
 * can't see them. Define them here, for PHPStan only, so analysis reflects
 * the real runtime environment these commands actually run in.
 */
if (! defined('EXIT_SUCCESS')) {
    define('EXIT_SUCCESS', 0);
}

if (! defined('EXIT_ERROR')) {
    define('EXIT_ERROR', 1);
}
