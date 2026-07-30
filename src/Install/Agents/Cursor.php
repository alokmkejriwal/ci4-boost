<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Install\Agents;

use CodeIgniterBoost\Boost\Support\BoostConfig;

class Cursor extends Agent
{
    public function name(): string
    {
        return 'cursor';
    }

    public function displayName(): string
    {
        return 'Cursor';
    }

    protected function projectMarkers(): array
    {
        return ['.cursor'];
    }

    public function mcpConfigPath(): ?string
    {
        return BoostConfig::get()->agents['cursor']['mcp_config_path'] ?? '.cursor/mcp.json';
    }

    public function guidelinesPath(): string
    {
        return BoostConfig::get()->agents['cursor']['guidelines_path'] ?? 'AGENTS.md';
    }

    public function skillsPath(): string
    {
        return BoostConfig::get()->agents['cursor']['skills_path'] ?? '.cursor/skills';
    }
}
