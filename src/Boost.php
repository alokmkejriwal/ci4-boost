<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost;

use CodeIgniterBoost\Boost\Install\Agents\Agent;
use CodeIgniterBoost\Boost\Install\Agents\Factory;

class Boost
{
    public const VERSION = '0.2.0';

    /**
     * The key the MCP server is registered under in each editor's config.
     */
    public const MCP_SERVER_KEY = 'codeigniter-boost';

    /**
     * Register an extra agent (editor) class at runtime, e.g. from
     * app/Config/Events.php, so consumers can support editors this package
     * doesn't ship out of the box.
     *
     * @param class-string<Agent> $class
     */
    public static function registerAgent(string $class): void
    {
        Factory::register($class);
    }

    /**
     * Absolute path to the package's bundled resources directory.
     */
    public static function resourcePath(string $append = ''): string
    {
        return dirname(__DIR__).DIRECTORY_SEPARATOR.'resources'
            .($append === '' ? '' : DIRECTORY_SEPARATOR.ltrim($append, '/\\'));
    }

    /**
     * The project root, with a trailing separator.
     */
    public static function basePath(): string
    {
        if (defined('ROOTPATH')) {
            return ROOTPATH;
        }

        return rtrim(getcwd() ?: '.', '/\\').DIRECTORY_SEPARATOR;
    }
}
