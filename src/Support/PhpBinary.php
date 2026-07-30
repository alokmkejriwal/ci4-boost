<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Support;

/**
 * Works out the exact command an editor should run to launch the MCP server.
 *
 * Editors spawn MCP servers with a bare environment — often without the user's
 * shell PATH — so a plain "php" can fail even though it works in a terminal.
 * We therefore prefer PHP_BINARY, the absolute path of the interpreter that is
 * running right now, which is by definition the correct one.
 */
class PhpBinary
{
    public static function path(): string
    {
        $configured = BoostConfig::get()->phpBinary;

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        // PHP_BINARY is empty on some exotic SAPIs; fall back to the name.
        return PHP_BINARY !== '' ? PHP_BINARY : 'php';
    }

    /**
     * Arguments for the MCP server command.
     *
     * --no-header is mandatory: without it CodeIgniter prints its CLI banner to
     * stdout ahead of the first JSON-RPC message and the handshake fails.
     *
     * @return list<string>
     */
    public static function sparkArgs(): array
    {
        return [self::sparkPath(), 'boost:mcp', '--no-header'];
    }

    /**
     * Path to the project's spark script.
     *
     * Absolute by default: editors set the server's working directory
     * inconsistently (and `spark` itself chdir()s into public/), so a relative
     * "spark" is not reliable.
     */
    public static function sparkPath(): string
    {
        $base = rtrim(
            defined('ROOTPATH') ? ROOTPATH : (getcwd() ?: '.'),
            '/\\',
        );

        return $base.DIRECTORY_SEPARATOR.'spark';
    }
}
