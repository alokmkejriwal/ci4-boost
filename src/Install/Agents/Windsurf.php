<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Install\Agents;

use CodeIgniterBoost\Boost\Support\BoostConfig;

class Windsurf extends Agent
{
    public function name(): string
    {
        return 'windsurf';
    }

    public function displayName(): string
    {
        return 'Windsurf';
    }

    protected function projectMarkers(): array
    {
        return ['.windsurf'];
    }

    public function mcpConfigPath(): ?string
    {
        return BoostConfig::get()->agents['windsurf']['mcp_config_path'] ?? '.windsurf/mcp.json';
    }

    public function guidelinesPath(): string
    {
        return BoostConfig::get()->agents['windsurf']['guidelines_path'] ?? '.windsurf/rules/codeigniter-boost.md';
    }

    public function skillsPath(): string
    {
        return BoostConfig::get()->agents['windsurf']['skills_path'] ?? '.windsurf/skills';
    }
}
