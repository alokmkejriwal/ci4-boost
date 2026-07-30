<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniterBoost\Boost\Boost;
use CodeIgniterBoost\Boost\Install\Agents\Factory;
use CodeIgniterBoost\Boost\Mcp\Server;
use CodeIgniterBoost\Boost\Mcp\ToolRegistry;
use CodeIgniterBoost\Boost\Support\BoostConfig;
use CodeIgniterBoost\Boost\Support\PhpBinary;
use Throwable;

/**
 * php spark boost:doctor
 *
 * Self-check. Exercises everything that has to work for an editor to talk to
 * this server — config, tool registry, the JSON-RPC handshake, each agent's
 * config file, and (optionally) a live database connection — and reports what
 * is broken instead of leaving the user to decode "server disconnected".
 */
class BoostDoctor extends BaseCommand
{
    protected $group       = 'Boost';
    protected $name        = 'boost:doctor';
    protected $description = 'Diagnose a CodeIgniter Boost install: config, tools, protocol handshake, agent wiring.';
    protected $usage       = 'boost:doctor [--verbose]';
    protected $options     = [
        '--verbose' => 'Also list every registered tool and run each read-only tool once.',
    ];

    protected int $failures = 0;

    protected int $warnings = 0;

    public function run(array $params): int
    {
        $verbose = array_key_exists('verbose', $params) || CLI::getOption('verbose') !== null;

        CLI::write('CodeIgniter Boost v'.Boost::VERSION.' — diagnostics', 'green');
        CLI::newLine();

        $this->checkEnvironment();
        $config   = $this->checkConfig();
        $registry = $this->checkTools($config, $verbose);
        $this->checkHandshake($registry);
        $this->checkAgents();
        $this->checkDatabase();

        if ($verbose && $registry instanceof ToolRegistry) {
            $this->runReadOnlyTools($registry);
        }

        CLI::newLine();

        if ($this->failures > 0) {
            CLI::error(sprintf('%d check(s) failed, %d warning(s).', $this->failures, $this->warnings));

            return EXIT_ERROR;
        }

        if ($this->warnings > 0) {
            CLI::write(sprintf('All critical checks passed, with %d warning(s).', $this->warnings), 'yellow');

            return EXIT_SUCCESS;
        }

        CLI::write('All checks passed.', 'green');

        return EXIT_SUCCESS;
    }

    protected function ok(string $message): void
    {
        CLI::write('  [ok]   '.$message, 'green');
    }

    protected function warn(string $message): void
    {
        $this->warnings++;
        CLI::write('  [warn] '.$message, 'yellow');
    }

    protected function fail(string $message): void
    {
        $this->failures++;
        CLI::write('  [FAIL] '.$message, 'red');
    }

    protected function checkEnvironment(): void
    {
        CLI::write('Environment', 'yellow');

        $this->ok('PHP '.PHP_VERSION);

        if (version_compare(PHP_VERSION, '8.1.0', '<')) {
            $this->fail('PHP 8.1+ is required.');
        }

        foreach (['json', 'mbstring'] as $extension) {
            if (extension_loaded($extension)) {
                $this->ok('Extension '.$extension.' loaded');
            } else {
                $this->fail('Extension '.$extension.' is required but not loaded.');
            }
        }

        $spark = PhpBinary::sparkPath();

        if (is_file($spark)) {
            $this->ok('spark found at '.$spark);
        } else {
            $this->fail('spark not found at '.$spark.' — is this a CodeIgniter 4 project root?');
        }

        $php = PhpBinary::path();

        if ($php === 'php') {
            $this->warn(
                'Could not resolve an absolute PHP path; editors may fail to launch the server '
                .'because they do not inherit your shell PATH. Set $phpBinary in app/Config/Boost.php.',
            );
        } else {
            $this->ok('PHP binary for editors: '.$php);
        }

        CLI::newLine();
    }

    protected function checkConfig(): ?object
    {
        CLI::write('Configuration', 'yellow');

        $published = is_file(rtrim(Boost::basePath(), '/\\').'/app/Config/Boost.php');

        if ($published) {
            $this->ok('app/Config/Boost.php is published');
        } else {
            $this->warn('app/Config/Boost.php not published — using package defaults. Run boost:install.');
        }

        try {
            $config = BoostConfig::get();
        } catch (Throwable $e) {
            $this->fail('Could not load Boost config: '.$e->getMessage());

            return null;
        }

        $config->enabled
            ? $this->ok('Boost is enabled')
            : $this->fail('Boost is disabled ($enabled = false); the MCP server will refuse to start.');

        $this->ok('database_query: '.($config->enableDatabaseQuery ? 'enabled' : 'disabled'));

        if ($config->enableEvaluateCode) {
            $this->warn(
                'evaluate_code is ENABLED. This grants the agent arbitrary PHP execution '
                .'(equivalent to shell access). Only acceptable in local development.',
            );

            if (defined('ENVIRONMENT') && ENVIRONMENT === 'production') {
                $this->fail('evaluate_code is enabled while ENVIRONMENT=production. Disable it now.');
            }
        } else {
            $this->ok('evaluate_code: disabled (default)');
        }

        CLI::newLine();

        return $config;
    }

    protected function checkTools(?object $config, bool $verbose): ?ToolRegistry
    {
        CLI::write('Tools', 'yellow');

        if ($config === null) {
            $this->fail('Skipped: no usable config.');
            CLI::newLine();

            return null;
        }

        try {
            /** @var \CodeIgniterBoost\Boost\Config\Boost $config */
            $registry = ToolRegistry::fromConfig($config);
        } catch (Throwable $e) {
            $this->fail('Could not build the tool registry: '.$e->getMessage());
            CLI::newLine();

            return null;
        }

        $this->ok($registry->count().' tool(s) registered');

        // A duplicate name would silently shadow a tool, so prove uniqueness.
        $names = $registry->names();

        if (count($names) !== count(array_unique($names))) {
            $this->fail('Duplicate tool names detected: '.implode(', ', $names));
        }

        foreach ($registry->all() as $tool) {
            $schema = $tool->inputSchema();

            if (($schema['type'] ?? null) !== 'object') {
                $this->fail($tool->name().': inputSchema must be of type "object".');
            }

            if (trim($tool->description()) === '') {
                $this->fail($tool->name().': empty description; agents will not know when to call it.');
            }

            if ($verbose) {
                CLI::write(sprintf(
                    '         %-22s %s',
                    $tool->name(),
                    $tool->isReadOnly() ? 'read-only' : 'MUTATING',
                ), 'dark_gray');
            }
        }

        CLI::newLine();

        return $registry;
    }

    /**
     * Drive a full initialize -> tools/list exchange through the real server
     * object, so a protocol regression is caught here rather than in the editor.
     */
    protected function checkHandshake(?ToolRegistry $registry): void
    {
        CLI::write('MCP protocol', 'yellow');

        if ($registry === null) {
            $this->fail('Skipped: no tool registry.');
            CLI::newLine();

            return;
        }

        $server = new Server($registry, 'codeigniter-boost', Boost::VERSION);

        $initialize = $server->handleLine(json_encode([
            'jsonrpc' => '2.0',
            'id'      => 1,
            'method'  => 'initialize',
            'params'  => [
                'protocolVersion' => Server::SUPPORTED_PROTOCOL_VERSIONS[0],
                'capabilities'    => [],
                'clientInfo'      => ['name' => 'boost:doctor', 'version' => Boost::VERSION],
            ],
        ]) ?: '');

        if (isset($initialize['result']['protocolVersion'])) {
            $this->ok('initialize -> protocol '.$initialize['result']['protocolVersion']);
        } else {
            $this->fail('initialize did not return a protocolVersion.');
        }

        $notification = $server->handleLine(json_encode([
            'jsonrpc' => '2.0',
            'method'  => 'notifications/initialized',
        ]) ?: '');

        $notification === null
            ? $this->ok('notifications/initialized correctly produced no reply')
            : $this->fail('notifications/initialized must not be answered.');

        $list = $server->handleLine(json_encode([
            'jsonrpc' => '2.0',
            'id'      => 2,
            'method'  => 'tools/list',
        ]) ?: '');

        $listed = $list['result']['tools'] ?? null;

        if (is_array($listed) && count($listed) === $registry->count()) {
            $this->ok('tools/list -> '.count($listed).' tool(s)');
        } else {
            $this->fail('tools/list did not return the expected tool set.');
        }

        $encoded = json_encode($list);

        if ($encoded === false) {
            $this->fail('tools/list response is not JSON-encodable.');
        } else {
            $this->ok('tools/list response encodes to valid JSON ('.strlen($encoded).' bytes)');
        }

        CLI::newLine();
    }

    protected function checkAgents(): void
    {
        CLI::write('Agents', 'yellow');

        $basePath = Boost::basePath();
        $detected = Factory::detected($basePath);

        if ($detected === []) {
            $this->warn('No agent configuration detected. Run boost:install.');
        }

        foreach (Factory::all() as $agent) {
            $isDetected   = $agent->detectInProject($basePath);
            $relativePath = $agent->mcpConfigPath();

            if (! $isDetected) {
                continue;
            }

            if ($relativePath === null) {
                $this->warn($agent->displayName().': detected, but must be wired up manually in the IDE.');

                continue;
            }

            $full = rtrim($basePath, '/\\').DIRECTORY_SEPARATOR.ltrim($relativePath, '/\\');

            if (! is_file($full)) {
                $this->warn($agent->displayName().': detected but '.$relativePath.' is missing. Run boost:install.');

                continue;
            }

            $this->checkAgentConfigFile($agent->displayName(), $relativePath, $full);
        }

        CLI::newLine();
    }

    protected function checkAgentConfigFile(string $label, string $relativePath, string $full): void
    {
        $contents = (string) file_get_contents($full);

        if (! str_contains($contents, Boost::MCP_SERVER_KEY)) {
            $this->warn($label.': '.$relativePath.' exists but has no '.Boost::MCP_SERVER_KEY.' entry. Run boost:install.');

            return;
        }

        // The single most common cause of a silently dead server.
        if (! str_contains($contents, '--no-header')) {
            $this->fail(
                $label.': '.$relativePath.' is missing the --no-header argument. '
                .'CodeIgniter\'s CLI banner will corrupt the JSON-RPC stream. Re-run boost:install.',
            );

            return;
        }

        if (str_ends_with($relativePath, '.json')) {
            if (json_decode($contents, true) === null) {
                $this->fail($label.': '.$relativePath.' is not valid JSON.');

                return;
            }
        }

        $this->ok($label.': '.$relativePath.' looks correct');
    }

    protected function checkDatabase(): void
    {
        CLI::write('Database', 'yellow');

        try {
            $db = db_connect();
            $db->initialize();

            $tables = $db->listTables();

            $this->ok(sprintf(
                'Connected (%s), %d table(s) visible',
                $db->DBDriver ?? 'unknown driver',
                is_array($tables) ? count($tables) : 0,
            ));
        } catch (Throwable $e) {
            // Not fatal: the non-database tools remain fully useful.
            $this->warn('Could not connect: '.$e->getMessage().' — database tools will return errors.');
        }

        CLI::newLine();
    }

    protected function runReadOnlyTools(ToolRegistry $registry): void
    {
        CLI::write('Read-only tool smoke test', 'yellow');

        foreach ($registry->all() as $tool) {
            if (! $tool->isReadOnly()) {
                CLI::write('  [skip] '.$tool->name().' (mutating)', 'dark_gray');

                continue;
            }

            // Tools requiring arguments can't be invoked blind.
            if (($tool->inputSchema()['required'] ?? []) !== []) {
                CLI::write('  [skip] '.$tool->name().' (requires arguments)', 'dark_gray');

                continue;
            }

            try {
                $result = $tool->handle([]);
                $json   = json_encode($result);

                if ($json === false) {
                    $this->fail($tool->name().': result is not JSON-encodable.');

                    continue;
                }

                if (is_array($result) && isset($result['error'])) {
                    $this->warn($tool->name().': returned an error -> '.(string) $result['error']);

                    continue;
                }

                $this->ok(sprintf('%s -> %d bytes', $tool->name(), strlen($json)));
            } catch (Throwable $e) {
                $this->fail($tool->name().' threw '.$e::class.': '.$e->getMessage());
            }
        }
    }
}
