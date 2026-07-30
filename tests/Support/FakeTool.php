<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Tests\Support;

use CodeIgniterBoost\Boost\Mcp\Contracts\ToolInterface;
use RuntimeException;

/**
 * A configurable tool used to drive the protocol layer without touching a real
 * CodeIgniter application.
 */
class FakeTool implements ToolInterface
{
    /**
     * @var list<array<string, mixed>>
     */
    public array $calls = [];

    /**
     * @param array<string, mixed>|string $result
     */
    public function __construct(
        protected string $toolName = 'fake_tool',
        protected mixed $result = ['ok' => true],
        protected bool $shouldThrow = false,
        protected bool $readOnly = true,
        /** @var array<string, mixed>|null */
        protected ?array $schema = null,
    ) {
    }

    public function name(): string
    {
        return $this->toolName;
    }

    public function description(): string
    {
        return 'A fake tool for testing.';
    }

    public function inputSchema(): array
    {
        return $this->schema ?? ['type' => 'object', 'properties' => new \stdClass()];
    }

    public function handle(array $arguments)
    {
        $this->calls[] = $arguments;

        if ($this->shouldThrow) {
            throw new RuntimeException('fake tool exploded');
        }

        return $this->result;
    }

    public function isReadOnly(): bool
    {
        return $this->readOnly;
    }
}
