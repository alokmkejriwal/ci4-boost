<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Install\Agents;

use CodeIgniterBoost\Boost\Support\BoostConfig;

class Antigravity extends Agent
{
    public function name(): string
    {
        return 'antigravity';
    }

    public function displayName(): string
    {
        return 'Antigravity';
    }

    /**
     * Deliberately does NOT include '.agents' — Codex uses `.agents/skills` for
     * its own skills, so treating that directory as an Antigravity marker made
     * every Codex project look like an Antigravity project too.
     */
    protected function projectMarkers(): array
    {
        return ['GEMINI.md', '.antigravity'];
    }

    /**
     * Antigravity currently has no documented project-level MCP config
     * file format (it's registered through the IDE's own MCP settings
     * panel), so - matching upstream Laravel Boost's own choice for this
     * agent - we only manage guidelines and skills here. `boost:install`
     * will print the `spark boost:mcp` command for you to paste into
     * Antigravity's MCP settings UI by hand.
     */
    public function mcpConfigPath(): ?string
    {
        return null;
    }

    public function guidelinesPath(): string
    {
        return BoostConfig::get()->agents['antigravity']['guidelines_path'] ?? 'AGENTS.md';
    }

    public function skillsPath(): string
    {
        return BoostConfig::get()->agents['antigravity']['skills_path'] ?? '.agents/skills';
    }
}
