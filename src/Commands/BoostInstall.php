<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniterBoost\Boost\Boost;
use CodeIgniterBoost\Boost\Install\Agents\Agent;
use CodeIgniterBoost\Boost\Install\Agents\Factory;
use CodeIgniterBoost\Boost\Install\GuidelineComposer;
use CodeIgniterBoost\Boost\Install\SkillInstaller;
use CodeIgniterBoost\Boost\Install\VendorResources;
use CodeIgniterBoost\Boost\Support\BoostConfig;
use CodeIgniterBoost\Boost\Support\PhpBinary;

/**
 * php spark boost:install
 *
 * Detects (or asks which) coding agents are used for this project, then
 * registers the MCP server, writes guideline files, and installs skills.
 */
class BoostInstall extends BaseCommand
{
    protected $group       = 'Boost';
    protected $name        = 'boost:install';
    protected $description = 'Configure CodeIgniter Boost (MCP server, guidelines, skills) for your coding agents.';
    protected $usage       = 'boost:install [--agents=claude_code,cursor] [--all] [--list]';
    protected $options     = [
        '--agents' => 'Comma-separated agent names to configure, skipping detection. See --list for valid names.',
        '--all'    => 'Configure every supported agent, whether or not it was detected.',
        '--list'   => 'List all supported agent names and exit.',
    ];

    public function run(array $params): int
    {
        if ($this->flag($params, 'list')) {
            $this->listAgents();

            return EXIT_SUCCESS;
        }

        $basePath = Boost::basePath();

        $agents = $this->resolveAgents($basePath, $params);

        if ($agents === []) {
            CLI::error('No agents selected — nothing to do.');
            CLI::write('Run "php spark boost:install --list" to see supported agents.');

            return EXIT_ERROR;
        }

        $this->publishConfig($basePath);

        CLI::newLine();
        CLI::write('Configuring CodeIgniter Boost for: '.implode(', ', array_map(
            static fn (Agent $agent): string => $agent->displayName(),
            $agents,
        )), 'green');

        CLI::newLine();
        $this->installMcpServers($agents, $basePath);
        CLI::newLine();
        $this->installGuidelines($agents, $basePath);
        CLI::newLine();
        $this->installSkills($agents, $basePath);

        CLI::newLine();
        CLI::write('Done. Restart your agent (or reload its MCP servers) to pick up the changes.', 'green');
        CLI::write('Verify the server starts with: php spark boost:doctor', 'dark_gray');

        return EXIT_SUCCESS;
    }

    /**
     * @param array<int|string, string|null> $params
     */
    protected function flag(array $params, string $name): bool
    {
        return array_key_exists($name, $params) || CLI::getOption($name) !== null;
    }

    /**
     * @param array<int|string, string|null> $params
     * @return list<Agent>
     */
    protected function resolveAgents(string $basePath, array $params): array
    {
        if ($this->flag($params, 'all')) {
            return Factory::all();
        }

        $requested = $params['agents'] ?? CLI::getOption('agents');

        if (is_string($requested) && trim($requested) !== '') {
            return $this->agentsByName($requested);
        }

        $detected = Factory::detected($basePath);

        if ($detected !== []) {
            CLI::write('Detected: '.implode(', ', array_map(
                static fn (Agent $agent): string => $agent->displayName(),
                $detected,
            )), 'dark_gray');

            return $detected;
        }

        CLI::write('No coding agent configuration detected in this project.', 'yellow');

        return $this->promptForAgents();
    }

    /**
     * @return list<Agent>
     */
    protected function agentsByName(string $csv): array
    {
        $names  = array_filter(array_map('trim', explode(',', $csv)));
        $agents = [];

        foreach ($names as $name) {
            $agent = Factory::find($name);

            if ($agent === null) {
                CLI::error("Unknown agent \"{$name}\" — skipping. Run \"boost:install --list\" for valid names.");

                continue;
            }

            $agents[] = $agent;
        }

        return $agents;
    }

    /**
     * @return list<Agent>
     */
    protected function promptForAgents(): array
    {
        $all     = Factory::all();
        $options = [];

        foreach ($all as $i => $agent) {
            $options[(string) ($i + 1)] = $agent->displayName();
        }

        CLI::newLine();
        CLI::write('Which coding agents should CodeIgniter Boost configure?', 'yellow');

        foreach ($options as $key => $label) {
            CLI::write(sprintf('  [%s] %s', $key, $label));
        }

        CLI::newLine();
        $answer = CLI::prompt('Enter numbers separated by commas (e.g. 1,3), or "all"');

        if (strtolower(trim($answer)) === 'all') {
            return $all;
        }

        $picked = [];

        foreach (explode(',', $answer) as $piece) {
            $index = (int) trim($piece) - 1;

            if (isset($all[$index])) {
                $picked[] = $all[$index];
            }
        }

        return $picked;
    }

    /**
     * @param list<Agent> $agents
     */
    protected function installMcpServers(array $agents, string $basePath): void
    {
        CLI::write('MCP server', 'yellow');

        $php  = PhpBinary::path();
        $args = PhpBinary::sparkArgs();

        foreach ($agents as $agent) {
            if (! $agent->supportsMcp()) {
                CLI::write('  - '.$agent->displayName().': no project-level MCP config format; add it in the IDE as:');
                CLI::write('      command: '.$php, 'dark_gray');
                CLI::write('      args:    '.implode(' ', $args), 'dark_gray');

                continue;
            }

            $ok = $agent->installMcp($basePath, Boost::MCP_SERVER_KEY, $php, $args);

            CLI::write(
                '  '.($ok ? '[ok]' : '[fail]').' '.$agent->displayName().': '.$agent->mcpConfigPath(),
                $ok ? 'green' : 'red',
            );
        }
    }

    /**
     * @param list<Agent> $agents
     */
    protected function installGuidelines(array $agents, string $basePath): void
    {
        CLI::write('Guidelines', 'yellow');

        $config   = BoostConfig::get();
        $vendor   = new VendorResources($basePath);
        $composer = new GuidelineComposer($basePath, Boost::resourcePath('guidelines'), $vendor);
        $composed = $composer->compose($config->customGuidelinePaths);

        $contributors = $vendor->contributingPackages();

        if ($contributors !== []) {
            CLI::write('  Including resources from: '.implode(', ', $contributors), 'dark_gray');
        }

        // Several agents share AGENTS.md; the composer replaces its own marked
        // block, so writing it more than once is harmless and idempotent.
        $written = [];

        foreach ($agents as $agent) {
            $path = $agent->guidelinesPath();

            if (isset($written[$path])) {
                CLI::write('  [ok] '.$agent->displayName().': '.$path.' (shared)', 'dark_gray');

                continue;
            }

            $ok             = $composer->write($agent, $composed);
            $written[$path] = true;

            CLI::write(
                '  '.($ok ? '[ok]' : '[fail]').' '.$agent->displayName().': '.$path,
                $ok ? 'green' : 'red',
            );
        }
    }

    /**
     * @param list<Agent> $agents
     */
    protected function installSkills(array $agents, string $basePath): void
    {
        CLI::write('Skills', 'yellow');

        $config    = BoostConfig::get();
        $installer = new SkillInstaller($basePath, Boost::resourcePath('skills'), new VendorResources($basePath));

        foreach ($agents as $agent) {
            $installed = $installer->install($agent, $config->customSkillPaths);
            $skipped   = $installer->lastSkipped();

            $summary = count($installed).' installed';

            if ($skipped !== []) {
                $summary .= ', '.count($skipped).' left alone (customized)';
            }

            CLI::write('  [ok] '.$agent->displayName().' -> '.$agent->skillsPath().': '.$summary, 'green');
        }
    }

    /**
     * Copy the app-side config stub to app/Config/Boost.php on first install so
     * config('Boost') resolves to a real, user-editable class. Never overwrites.
     */
    protected function publishConfig(string $basePath): void
    {
        $dest = rtrim($basePath, '/\\').DIRECTORY_SEPARATOR.'app'
            .DIRECTORY_SEPARATOR.'Config'.DIRECTORY_SEPARATOR.'Boost.php';

        if (is_file($dest)) {
            return;
        }

        $stub = Boost::resourcePath('stubs/Boost.php.stub');

        if (! is_file($stub)) {
            return;
        }

        $dir = dirname($dest);

        if (! is_dir($dir)) {
            CLI::error('Could not find '.$dir.' — is this the root of a CodeIgniter 4 project?');

            return;
        }

        if (copy($stub, $dest)) {
            CLI::write('Published app/Config/Boost.php', 'green');
        } else {
            CLI::error('Could not write app/Config/Boost.php');
        }
    }

    protected function listAgents(): void
    {
        CLI::write('Supported agents:', 'yellow');
        CLI::newLine();

        foreach (Factory::all() as $agent) {
            CLI::write(sprintf(
                '  %-14s %-26s mcp: %s',
                $agent->name(),
                $agent->displayName(),
                $agent->mcpConfigPath() ?? '(manual)',
            ));
        }
    }
}
