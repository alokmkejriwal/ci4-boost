<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Install\Agents;

use CodeIgniterBoost\Boost\Support\BoostConfig;

class Zed extends Agent
{
    public function name(): string
    {
        return 'zed';
    }

    public function displayName(): string
    {
        return 'Zed';
    }

    protected function projectMarkers(): array
    {
        return ['.zed'];
    }

    public function mcpConfigPath(): ?string
    {
        return BoostConfig::get()->agents['zed']['mcp_config_path'] ?? '.zed/settings.json';
    }

    public function mcpConfigKey(): string
    {
        return 'context_servers';
    }

    public function guidelinesPath(): string
    {
        return BoostConfig::get()->agents['zed']['guidelines_path'] ?? 'AGENTS.md';
    }

    public function skillsPath(): string
    {
        return BoostConfig::get()->agents['zed']['skills_path'] ?? '.zed/skills';
    }

    /**
     * @param list<string>          $args
     * @param array<string, string> $env
     * @return array<string, mixed>
     */
    protected function mcpServerConfig(string $command, array $args, array $env): array
    {
        // Zed nests the command under a "command" object and expects an
        // explicit "source" flag identifying it as custom.
        return [
            'source'  => 'custom',
            'command' => $command,
            'args'    => $args,
            'env'     => $env === [] ? new \stdClass() : $env,
        ];
    }
}
