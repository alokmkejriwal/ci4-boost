<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Tests\Unit;

use CodeIgniterBoost\Boost\Config\Boost as BoostConfigClass;
use CodeIgniterBoost\Boost\Mcp\Contracts\ToolInterface;
use CodeIgniterBoost\Boost\Mcp\ToolRegistry;
use CodeIgniterBoost\Boost\Tests\Support\FakeTool;
use CodeIgniterBoost\Boost\Tests\Support\TestCase;

final class ToolRegistryTest extends TestCase
{
    public function testDefaultConfigDoesNotExposeEvaluateCode(): void
    {
        // Arbitrary code execution must be opt-in. A default install should not
        // even advertise the tool, let alone allow calling it.
        $registry = ToolRegistry::fromConfig(new BoostConfigClass());

        $this->assertNotContains('evaluate_code', $registry->names());
        $this->assertNull($registry->find('evaluate_code'));
    }

    public function testEvaluateCodeAppearsOnlyWhenExplicitlyEnabled(): void
    {
        $config                     = new BoostConfigClass();
        $config->enableEvaluateCode = true;

        $this->assertContains('evaluate_code', ToolRegistry::fromConfig($config)->names());
    }

    public function testDatabaseQueryCanBeDisabled(): void
    {
        $config                      = new BoostConfigClass();
        $config->enableDatabaseQuery = false;

        $this->assertNotContains('database_query', ToolRegistry::fromConfig($config)->names());
    }

    public function testDatabaseQueryIsPresentByDefault(): void
    {
        $this->assertContains('database_query', ToolRegistry::fromConfig(new BoostConfigClass())->names());
    }

    public function testCoreToolsAreAllRegistered(): void
    {
        $names = ToolRegistry::fromConfig(new BoostConfigClass())->names();

        foreach ([
            'application_info',
            'database_connections',
            'database_schema',
            'database_query',
            'route_list',
            'migration_status',
            'model_inspector',
            'filter_list',
            'event_list',
            'validation_rule_list',
            'shield_info',
            'service_list',
            'config_dump',
            'read_log_entries',
            'last_error',
            'get_absolute_url',
            'search_docs',
        ] as $expected) {
            $this->assertContains($expected, $names, $expected.' should be registered by default');
        }
    }

    public function testEveryToolExposesUsableMetadata(): void
    {
        $config                     = new BoostConfigClass();
        $config->enableEvaluateCode = true;

        foreach (ToolRegistry::fromConfig($config)->all() as $tool) {
            $name = $tool->name();

            $this->assertInstanceOf(ToolInterface::class, $tool);
            $this->assertTrue($name !== '', 'Tool name must not be empty');
            $this->assertSame(
                $name,
                strtolower($name),
                $name.': tool names should be lower snake_case',
            );
            $this->assertTrue(
                strlen($tool->description()) > 40,
                $name.': description is too short for an agent to route on',
            );

            $schema = $tool->inputSchema();
            $this->assertSame('object', $schema['type'] ?? null, $name.': schema must be an object');
            $this->assertArrayHasKey('properties', $schema, $name.': schema needs a properties key');

            // The whole schema must survive a JSON round-trip, since it goes
            // over the wire verbatim in tools/list.
            $this->assertIsString(json_encode($schema), $name.': schema must be JSON-encodable');
        }
    }

    public function testRequiredSchemaFieldsAreDeclaredInProperties(): void
    {
        $config                     = new BoostConfigClass();
        $config->enableEvaluateCode = true;

        foreach (ToolRegistry::fromConfig($config)->all() as $tool) {
            $schema     = $tool->inputSchema();
            $required   = $schema['required'] ?? [];
            $properties = $schema['properties'] ?? [];

            if ($required === [] || ! is_array($properties)) {
                continue;
            }

            foreach ($required as $field) {
                $this->assertArrayHasKey(
                    $field,
                    $properties,
                    $tool->name().": required field '{$field}' is not described in properties",
                );
            }
        }
    }

    public function testOnlyEvaluateCodeIsMarkedAsMutating(): void
    {
        $config                     = new BoostConfigClass();
        $config->enableEvaluateCode = true;

        foreach (ToolRegistry::fromConfig($config)->all() as $tool) {
            if ($tool->name() === 'evaluate_code') {
                $this->assertFalse($tool->isReadOnly(), 'evaluate_code must not claim to be read-only');

                continue;
            }

            $this->assertTrue($tool->isReadOnly(), $tool->name().' should be read-only');
        }
    }

    public function testAdditionalToolsFromConfigAreRegistered(): void
    {
        $config                  = new BoostConfigClass();
        $config->additionalTools = [ExtraRegistryTool::class];

        $this->assertContains('extra_registry_tool', ToolRegistry::fromConfig($config)->names());
    }

    public function testUnknownAdditionalToolClassIsIgnoredRatherThanFatal(): void
    {
        $config                  = new BoostConfigClass();
        $config->additionalTools = ['This\\Class\\Does\\Not\\Exist'];

        // A typo in user config must not take the whole server down.
        $this->assertGreaterThan(0, ToolRegistry::fromConfig($config)->count());
    }

    public function testAddingAToolTwiceReplacesRatherThanDuplicates(): void
    {
        $registry = new ToolRegistry();
        $registry->add(new FakeTool('same_name'));
        $registry->add(new FakeTool('same_name'));

        $this->assertSame(1, $registry->count());
    }

    public function testAllReturnsAJsonList(): void
    {
        $registry = new ToolRegistry();
        $registry->add(new FakeTool('a'));
        $registry->add(new FakeTool('b'));

        $this->assertTrue(array_is_list($registry->all()));
    }
}

/**
 * Declared here rather than in Support/ because it exists purely to prove the
 * additionalTools config hook works.
 */
final class ExtraRegistryTool extends \CodeIgniterBoost\Boost\Mcp\BaseTool
{
    public function name(): string
    {
        return 'extra_registry_tool';
    }

    public function description(): string
    {
        return 'A third-party tool registered through the additionalTools config option.';
    }

    public function handle(array $arguments): array
    {
        return ['ok' => true];
    }
}
