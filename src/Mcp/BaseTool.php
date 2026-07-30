<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp;

use CodeIgniterBoost\Boost\Mcp\Contracts\ToolInterface;

/**
 * Convenience base class: most tools take no arguments and are read-only.
 */
abstract class BaseTool implements ToolInterface
{
    /**
     * @return array<string, mixed>
     */
    public function inputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => new \stdClass(),
        ];
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    /**
     * Helper for building an object schema with named properties.
     *
     * @param array<string, array<string, mixed>> $properties
     * @param list<string>                        $required
     * @return array<string, mixed>
     */
    protected function objectSchema(array $properties, array $required = []): array
    {
        $schema = [
            'type'       => 'object',
            'properties' => $properties,
        ];

        if ($required !== []) {
            $schema['required'] = $required;
        }

        return $schema;
    }
}
