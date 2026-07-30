<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Install\Agents;

use CodeIgniterBoost\Boost\Support\BoostConfig;

class ClaudeCode extends Agent
{
    public function name(): string
    {
        return 'claude_code';
    }

    public function displayName(): string
    {
        return 'Claude Code';
    }

    protected function projectMarkers(): array
    {
        return ['.claude', 'CLAUDE.md'];
    }

    public function mcpConfigPath(): ?string
    {
        return BoostConfig::get()->agents['claude_code']['mcp_config_path'] ?? '.mcp.json';
    }

    public function guidelinesPath(): string
    {
        return BoostConfig::get()->agents['claude_code']['guidelines_path'] ?? 'CLAUDE.md';
    }

    public function skillsPath(): string
    {
        return BoostConfig::get()->agents['claude_code']['skills_path'] ?? '.claude/skills';
    }
}
