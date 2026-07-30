<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp;

use CodeIgniterBoost\Boost\Config\Boost as BoostConfigClass;
use CodeIgniterBoost\Boost\Mcp\Contracts\ToolInterface;
use CodeIgniterBoost\Boost\Mcp\Tools;

class ToolRegistry
{
    /**
     * @var array<string, ToolInterface>
     */
    protected array $tools = [];

    /**
     * The tools shipped with the package, in the order they're advertised.
     *
     * @var list<class-string<ToolInterface>>
     */
    public const DEFAULT_TOOLS = [
        Tools\ApplicationInfo::class,
        Tools\DatabaseConnections::class,
        Tools\DatabaseSchema::class,
        Tools\DatabaseQuery::class,
        Tools\RouteList::class,
        Tools\MigrationStatus::class,
        Tools\ModelInspector::class,
        Tools\FilterList::class,
        Tools\EventList::class,
        Tools\ValidationRuleList::class,
        Tools\ShieldInfo::class,
        Tools\ServiceList::class,
        Tools\ConfigDump::class,
        Tools\ReadLogEntries::class,
        Tools\LastError::class,
        Tools\GetAbsoluteUrl::class,
        Tools\SearchDocs::class,
        Tools\EvaluateCode::class,
    ];

    /**
     * Build a registry honouring the app's Boost config, so tools the user
     * disabled are never advertised in tools/list at all (rather than being
     * offered and then refusing every call).
     */
    public static function fromConfig(BoostConfigClass $config): self
    {
        $registry = new self();

        foreach (self::DEFAULT_TOOLS as $class) {
            if ($class === Tools\EvaluateCode::class && ! $config->enableEvaluateCode) {
                continue;
            }

            if ($class === Tools\DatabaseQuery::class && ! $config->enableDatabaseQuery) {
                continue;
            }

            $registry->add(new $class());
        }

        foreach ($config->additionalTools as $class) {
            if (is_string($class) && class_exists($class)) {
                $tool = new $class();

                if ($tool instanceof ToolInterface) {
                    $registry->add($tool);
                }
            }
        }

        return $registry;
    }

    public function add(ToolInterface $tool): static
    {
        $this->tools[$tool->name()] = $tool;

        return $this;
    }

    public function find(string $name): ?ToolInterface
    {
        return $this->tools[$name] ?? null;
    }

    /**
     * @return list<ToolInterface>
     */
    public function all(): array
    {
        return array_values($this->tools);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->tools);
    }

    public function count(): int
    {
        return count($this->tools);
    }
}
