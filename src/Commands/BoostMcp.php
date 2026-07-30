<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniterBoost\Boost\Boost;
use CodeIgniterBoost\Boost\Mcp\Server;
use CodeIgniterBoost\Boost\Mcp\StderrInputOutput;
use CodeIgniterBoost\Boost\Mcp\ToolRegistry;
use CodeIgniterBoost\Boost\Support\BoostConfig;
use Throwable;

/**
 * php spark boost:mcp --no-header
 *
 * Starts the MCP server on stdio. Your editor launches this; you don't run it
 * by hand.
 *
 * `--no-header` is REQUIRED and not optional politeness: CodeIgniter's
 * Boot::initializeConsole() writes "CodeIgniter vX Command Line Tool ..." to
 * STDOUT before any command runs, which would sit in front of the first
 * JSON-RPC message and break the handshake. `boost:install` always writes the
 * flag into the generated MCP config; this command additionally refuses to
 * start without it so the failure is a clear message rather than a silent,
 * baffling "server disconnected" in the editor.
 */
class BoostMcp extends BaseCommand
{
    protected $group       = 'Boost';
    protected $name        = 'boost:mcp';
    protected $description = 'Start the CodeIgniter Boost MCP server on stdio. Launched by your editor, not by hand.';
    protected $usage       = 'boost:mcp --no-header';
    protected $options     = [
        '--no-header' => 'Required. Suppresses CodeIgniter\'s CLI banner, which would corrupt the JSON-RPC stream.',
    ];

    public function run(array $params): int
    {
        // From here on, STDOUT belongs exclusively to JSON-RPC.
        // PHP notices/warnings go to STDERR instead of being printed inline
        // (spark turns display_errors on, which would otherwise inject text
        // into the protocol stream).
        ini_set('display_errors', 'stderr');
        ini_set('log_errors', '0');

        if (! $this->headerWasSuppressed()) {
            fwrite(STDERR, $this->missingFlagMessage());

            return EXIT_ERROR;
        }

        $config = BoostConfig::get();

        if (! $config->enabled) {
            fwrite(STDERR, "[codeigniter-boost] Disabled via app/Config/Boost.php (\$enabled = false).\n");

            return EXIT_ERROR;
        }

        // Redirect any stray CLI::write() from framework or app code (a model
        // constructor, an event listener, a deprecation notice) to STDERR, so
        // it can never land in the middle of a JSON-RPC message.
        $this->silenceCliOutput();

        try {
            $registry = ToolRegistry::fromConfig($config);
        } catch (Throwable $e) {
            fwrite(STDERR, '[codeigniter-boost] Could not build the tool registry: '.$e->getMessage()."\n");

            return EXIT_ERROR;
        }

        fwrite(STDERR, sprintf(
            "[codeigniter-boost] v%s ready on stdio with %d tool(s).\n",
            Boost::VERSION,
            $registry->count(),
        ));

        $server = (new Server($registry, 'codeigniter-boost', Boost::VERSION))
            ->withStreams(STDIN, STDOUT, STDERR);

        try {
            return $server->listen();
        } catch (Throwable $e) {
            fwrite(STDERR, '[codeigniter-boost] Fatal: '.$e->getMessage()."\n");

            return EXIT_ERROR;
        }
    }

    /**
     * The framework consumes --no-header before commands see $params, so check
     * the raw argv rather than the parsed options.
     */
    protected function headerWasSuppressed(): bool
    {
        $argv = $_SERVER['argv'] ?? [];

        return is_array($argv) && in_array('--no-header', $argv, true);
    }

    protected function silenceCliOutput(): void
    {
        // CLI::setInputOutput() is marked @internal by the framework, so guard
        // rather than assume: losing this protection is survivable, a crash on
        // startup is not.
        if (method_exists(CLI::class, 'setInputOutput') && class_exists(StderrInputOutput::class)) {
            try {
                CLI::setInputOutput(new StderrInputOutput());
            } catch (Throwable) {
                // Non-fatal.
            }
        }
    }

    protected function missingFlagMessage(): string
    {
        return <<<'TXT'
        [codeigniter-boost] Refusing to start without --no-header.

        CodeIgniter prints a CLI banner to stdout before commands run, which would
        corrupt the MCP JSON-RPC stream and make your editor report the server as
        disconnected.

        Run `php spark boost:install` to (re)write your editor's MCP config with the
        correct arguments, or register the server manually as:

            command: php
            args:    spark boost:mcp --no-header

        TXT;
    }
}
