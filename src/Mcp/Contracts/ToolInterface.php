<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Contracts;

/**
 * A single MCP tool exposed to the coding agent.
 */
interface ToolInterface
{
    /**
     * Tool name as the agent sees it. Must be unique, snake_case.
     */
    public function name(): string;

    /**
     * Human/agent-readable description. This is the single most important
     * thing for getting the agent to call the tool at the right moment, so
     * say plainly what it returns and when to reach for it.
     */
    public function description(): string;

    /**
     * JSON Schema (draft 2020-12 subset) describing the arguments object.
     *
     * @return array<string, mixed>
     */
    public function inputSchema(): array;

    /**
     * Run the tool.
     *
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>|string
     */
    public function handle(array $arguments);

    /**
     * True when the tool cannot mutate application or database state.
     * Surfaced to clients as the `readOnlyHint` annotation so they can
     * decide whether to auto-approve the call.
     */
    public function isReadOnly(): bool;
}
