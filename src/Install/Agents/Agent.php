<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Install\Agents;

use CodeIgniterBoost\Boost\Install\Mcp\JsonFileWriter;
use CodeIgniterBoost\Boost\Install\Mcp\TomlFileWriter;

/**
 * Base class for a supported coding agent / IDE.
 *
 * Each concrete agent describes: how to detect itself in a project, where
 * its MCP config file lives (and under which JSON/TOML key), where its
 * "always loaded" guideline file lives, and where its on-demand skill
 * files should be written.
 */
abstract class Agent
{
    abstract public function name(): string;

    abstract public function displayName(): string;

    /**
     * Cheap, filesystem-only check for whether this agent is already used
     * in the given project (its config dir/file already exists).
     */
    public function detectInProject(string $basePath): bool
    {
        foreach ($this->projectMarkers() as $marker) {
            if (file_exists(rtrim($basePath, '/').'/'.$marker)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Relative paths/files (from the project root) that indicate this
     * agent is already configured for the project.
     *
     * @return list<string>
     */
    abstract protected function projectMarkers(): array;

    /**
     * Relative path to this agent's MCP server config file, or null if the
     * agent has no file-based MCP config (e.g. it must be configured by
     * hand inside the IDE).
     */
    public function mcpConfigPath(): ?string
    {
        return null;
    }

    /**
     * Top-level JSON/TOML key servers are nested under.
     */
    public function mcpConfigKey(): string
    {
        return 'mcpServers';
    }

    /**
     * Relative path to the always-loaded guidelines file for this agent.
     */
    abstract public function guidelinesPath(): string;

    /**
     * Relative path to the directory this agent reads on-demand
     * SKILL.md folders from.
     */
    abstract public function skillsPath(): string;

    /**
     * Whether this agent supports being registered as an MCP server at
     * all (some agents only support guidelines/skills, no MCP).
     */
    public function supportsMcp(): bool
    {
        return $this->mcpConfigPath() !== null;
    }

    /**
     * Write (merge) this project's Boost MCP server entry into the agent's
     * config file.
     *
     * $basePath must be the project root. It is required rather than optional
     * because `spark` chdir()s into public/ before commands run, so resolving
     * the agent's relative config path against the current working directory
     * would silently write .mcp.json (and friends) into public/.
     *
     * @param list<string>          $args
     * @param array<string, string> $env
     */
    public function installMcp(string $basePath, string $serverKey, string $command, array $args = [], array $env = []): bool
    {
        $relativePath = $this->mcpConfigPath();

        if ($relativePath === null) {
            return false;
        }

        $path = rtrim($basePath, '/\\').DIRECTORY_SEPARATOR.ltrim($relativePath, '/\\');

        $config = $this->mcpServerConfig($command, $args, $env);

        $writer = str_ends_with($relativePath, '.toml')
            ? new TomlFileWriter($path)
            : new JsonFileWriter($path);

        return $writer
            ->configKey($this->mcpConfigKey())
            ->addServerConfig($serverKey, $config)
            ->save();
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
