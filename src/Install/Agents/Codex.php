<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Install\Agents;

use CodeIgniterBoost\Boost\Support\BoostConfig;

class Codex extends Agent
{
    public function name(): string
    {
        return 'codex';
    }

    public function displayName(): string
    {
        return 'Codex CLI';
    }

    protected function projectMarkers(): array
    {
        return ['.codex/config.toml'];
    }

    public function mcpConfigPath(): ?string
    {
        return BoostConfig::get()->agents['codex']['mcp_config_path'] ?? '.codex/config.toml';
    }

    public function mcpConfigKey(): string
    {
        return 'mcp_servers';
    }

    public function guidelinesPath(): string
    {
        return BoostConfig::get()->agents['codex']['guidelines_path'] ?? 'AGENTS.md';
    }

    public function skillsPath(): string
    {
        return BoostConfig::get()->agents['codex']['skills_path'] ?? '.agents/skills';
    }

    /**
     * @param list<string>          $args
     * @param array<string, string> $env
     * @return array<string, mixed>
     */
    protected function mcpServerConfig(string $command, array $args, array $env): array
    {
        $config = [
            'command' => $command,
            'args'    => $args,
        ];

        if ($env !== []) {
            $config['env'] = $env;
        }

        return $config;
    }
}
