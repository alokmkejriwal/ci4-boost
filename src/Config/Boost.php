<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Default Boost configuration.
 *
 * Don't edit this file — it lives in vendor/ and gets overwritten on
 * every `composer update`. `php spark boost:install` publishes a thin
 * `app/Config/Boost.php` that extends this class; override any property
 * there instead.
 */
class Boost extends BaseConfig
{
    /**
     * Master switch. When false, `spark boost:mcp` still boots but every
     * tool call is rejected.
     */
    public bool $enabled = true;

    /**
     * Allow the `evaluate_code` tool (arbitrary PHP execution in app
     * context, Tinker-style). OFF by default because it is the most
     * dangerous tool in the box. Only enable it in local development.
     */
    public bool $enableEvaluateCode = false;

    /**
     * Allow database_query to run against the database at all. When false
     * the tool refuses every call.
     */
    public bool $enableDatabaseQuery = true;

    /**
     * Extra allow-listed SQL statement keywords for database_query, on top
     * of the built-in read-only set (SELECT, SHOW, EXPLAIN, DESCRIBE, WITH).
     *
     * @var list<string>
     */
    public array $additionalReadOnlyKeywords = [];

    /**
     * Maximum number of rows database_query will return before
     * truncating, to keep agent context small.
     */
    public int $maxRows = 200;

    /**
     * Maximum number of log lines read_log_entries will return.
     */
    public int $maxLogLines = 200;

    /**
     * Absolute path to the PHP binary editors should use to launch the MCP
     * server. Leave null to use PHP_BINARY (the interpreter running
     * `boost:install`), which is almost always what you want — editors spawn
     * MCP servers without your shell PATH, so a bare "php" often fails.
     */
    public ?string $phpBinary = null;

    /**
     * Extra MCP tool classes to expose, on top of the bundled ones. Each must
     * implement CodeIgniterBoost\Boost\Mcp\Contracts\ToolInterface and be
     * constructible with no arguments.
     *
     * @var list<class-string<\CodeIgniterBoost\Boost\Mcp\Contracts\ToolInterface>>
     */
    public array $additionalTools = [];

    /**
     * Per-agent path overrides. Leave empty to use each agent's default
     * (see src/Install/Agents/*.php).
     *
     * @var array<string, array{mcp_config_path?: string, guidelines_path?: string, skills_path?: string}>
     */
    public array $agents = [];

    /**
     * Directories (relative to project root) scanned for custom guideline
     * markdown files, merged on top of the bundled ones.
     *
     * @var list<string>
     */
    public array $customGuidelinePaths = [
        '.ai/guidelines',
    ];

    /**
     * Directories (relative to project root) scanned for custom
     * SKILL.md folders, merged on top of the bundled ones.
     *
     * @var list<string>
     */
    public array $customSkillPaths = [
        '.ai/skills',
    ];
}
