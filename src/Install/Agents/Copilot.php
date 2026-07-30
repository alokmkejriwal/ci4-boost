<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Install\Agents;

use CodeIgniterBoost\Boost\Support\BoostConfig;

/**
 * GitHub Copilot in VS Code. VS Code's MCP config uses a top-level
 * "servers" key (not "mcpServers") and each server object needs a "type".
 */
class Copilot extends Agent
{
    public function name(): string
    {
        return 'copilot';
    }

    public function displayName(): string
    {
        return 'GitHub Copilot (VS Code)';
    }

    protected function projectMarkers(): array
    {
        return ['.vscode/mcp.json'];
    }

    public function mcpConfigPath(): ?string
    {
        return BoostConfig::get()->agents['copilot']['mcp_config_path'] ?? '.vscode/mcp.json';
    }

    public function mcpConfigKey(): string
    {
        return 'servers';
    }

    public function guidelinesPath(): string
    {
        return BoostConfig::get()->agents['copilot']['guidelines_path'] ?? 'AGENTS.md';
    }

    public function skillsPath(): string
    {
        return BoostConfig::get()->agents['copilot']['skills_path'] ?? '.github/skills';
    }

    /**
     * @param list<string>          $args
     * @param array<string, string> $env
     * @return array<string, mixed>
     */
    protected function mcpServerConfig(string $command, array $args, array $env): array
    {
        $config = [
            'type'    => 'stdio',
            'command' => $command,
            'args'    => $args,
        ];

        if ($env !== []) {
            $config['env'] = $env;
        }

        return $config;
    }
}
