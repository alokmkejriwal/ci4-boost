<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use CodeIgniterBoost\Boost\Mcp\BaseTool;
use Throwable;

class FilterList extends BaseTool
{
    public function name(): string
    {
        return 'filter_list';
    }

    public function description(): string
    {
        return 'Read app/Config/Filters.php: registered filter aliases, which filters run globally before/after '
            .'every request, per-method filters, and per-URI filter bindings. Filters are CodeIgniter\'s '
            .'equivalent of middleware — check this before adding one so you do not duplicate existing auth, '
            .'CORS, or throttling logic, and to know what already runs before a controller.';
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        try {
            $config = config('Filters');
        } catch (Throwable $e) {
            return ['error' => 'Could not read Filters config: '.$e->getMessage()];
        }

        // config() returns null for a missing config rather than throwing, so a
        // null check is required in addition to the try/catch above.
        if (! is_object($config)) {
            return ['error' => 'app/Config/Filters.php could not be loaded.'];
        }

        $result = [
            'aliases' => $this->stringifyAliases($config->aliases ?? []),
            'globals' => $config->globals ?? [],
            'methods' => $config->methods ?? [],
            'filters' => $config->filters ?? [],
        ];

        // CI4 4.5+ adds required filters that always run regardless of config.
        if (property_exists($config, 'required')) {
            $result['required'] = $config->required;
        }

        return $result;
    }

    /**
     * Alias values may be a single class string or a list of them.
     *
     * @param array<string, mixed> $aliases
     * @return array<string, list<string>|string>
     */
    protected function stringifyAliases(array $aliases): array
    {
        $out = [];

        foreach ($aliases as $alias => $value) {
            $out[(string) $alias] = is_array($value)
                ? array_values(array_map('strval', $value))
                : (string) $value;
        }

        return $out;
    }
}
