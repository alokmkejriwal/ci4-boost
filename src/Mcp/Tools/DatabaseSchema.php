<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use CodeIgniterBoost\Boost\Mcp\BaseTool;
use Throwable;

class DatabaseSchema extends BaseTool
{
    public function name(): string
    {
        return 'database_schema';
    }

    public function description(): string
    {
        return 'Read the live database schema: table names, columns, indexes, and foreign keys. '
            .'Call with summary=true first for a cheap overview (table names plus column types only), '
            .'then call again with summary=false and a filter to pull full detail for just the tables '
            .'you need. Always prefer this over guessing column names.';
    }

    /**
     * @return array<string, mixed>
     */
    public function inputSchema(): array
    {
        return $this->objectSchema([
            'summary' => [
                'type'        => 'boolean',
                'description' => 'Return only table names and column types. Cheap. Defaults to true.',
            ],
            'filter' => [
                'type'        => 'string',
                'description' => 'Only include tables whose name contains this substring (case-insensitive).',
            ],
            'connection' => [
                'type'        => 'string',
                'description' => 'Database group name from app/Config/Database.php. Defaults to the default group.',
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        $summary    = (bool) ($arguments['summary'] ?? true);
        $filter     = (string) ($arguments['filter'] ?? '');
        $connection = $arguments['connection'] ?? null;
        $connection = is_string($connection) && $connection !== '' ? $connection : null;

        try {
            $db = db_connect($connection);
        } catch (Throwable $e) {
            return ['error' => 'Could not connect to the database: '.$e->getMessage()];
        }

        try {
            $tables = $this->tables($db, $filter);
        } catch (Throwable $e) {
            return ['error' => 'Could not list tables: '.$e->getMessage()];
        }

        $result = [
            'driver'      => $db->DBDriver ?? null,
            'database'    => $db->getDatabase(),
            'table_count' => count($tables),
        ];

        $result['tables'] = $summary
            ? $this->columnTypes($db, $tables)
            : $this->structures($db, $tables);

        return $result;
    }

    /**
     * @return list<string>
     */
    protected function tables(object $db, string $filter): array
    {
        $tables = $db->listTables() ?: [];

        if ($filter === '') {
            return array_values($tables);
        }

        return array_values(array_filter(
            $tables,
            static fn ($table): bool => str_contains(strtolower((string) $table), strtolower($filter))
        ));
    }

    /**
     * @param list<string> $tables
     * @return array<string, array<string, string>|array{error: string}>
     */
    protected function columnTypes(object $db, array $tables): array
    {
        $out = [];

        foreach ($tables as $table) {
            try {
                $types = [];

                foreach ($db->getFieldData($table) as $field) {
                    $field                          = $this->toArray($field);
                    $types[$field['name'] ?? '?']   = $field['type'] ?? 'unknown';
                }

                $out[$table] = $types;
            } catch (Throwable $e) {
                $out[$table] = ['error' => $e->getMessage()];
            }
        }

        return $out;
    }

    /**
     * @param list<string> $tables
     * @return array<string, array<string, mixed>>
     */
    protected function structures(object $db, array $tables): array
    {
        $out = [];

        foreach ($tables as $table) {
            $out[$table] = $this->structureFor($db, $table);
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    protected function structureFor(object $db, string $table): array
    {
        $structure = [];

        // Each of these is fetched independently: on MariaDB a user may have
        // rights to read columns but not index/constraint metadata, and a
        // partial answer is far more useful to the agent than a hard failure.
        try {
            $structure['columns'] = array_map([$this, 'toArray'], $db->getFieldData($table) ?: []);
        } catch (Throwable $e) {
            $structure['columns'] = ['error' => $e->getMessage()];
        }

        try {
            $structure['indexes'] = array_map([$this, 'toArray'], $db->getIndexData($table) ?: []);
        } catch (Throwable $e) {
            $structure['indexes'] = ['error' => $e->getMessage()];
        }

        try {
            $structure['foreign_keys'] = array_map([$this, 'toArray'], $db->getForeignKeyData($table) ?: []);
        } catch (Throwable $e) {
            $structure['foreign_keys'] = ['error' => $e->getMessage()];
        }

        return $structure;
    }

    /**
     * CI4's metadata methods return stdClass objects; flatten them so they
     * serialize predictably.
     *
     * @return array<string, mixed>
     */
    protected function toArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_object($value)) {
            return get_object_vars($value);
        }

        return ['value' => $value];
    }
}
