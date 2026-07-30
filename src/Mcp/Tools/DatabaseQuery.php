<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use CodeIgniterBoost\Boost\Mcp\BaseTool;
use CodeIgniterBoost\Boost\Support\BoostConfig;
use CodeIgniterBoost\Boost\Support\SqlSafety;
use Throwable;

class DatabaseQuery extends BaseTool
{
    public function name(): string
    {
        return 'database_query';
    }

    public function description(): string
    {
        return 'Execute a READ-ONLY SQL query (SELECT, SHOW, EXPLAIN, DESCRIBE, or a CTE resolving to '
            .'SELECT) against a configured connection and get the rows back. Anything that could mutate '
            .'data or schema is refused. Use EXPLAIN through this tool to diagnose slow queries. Row count '
            .'is capped by the maxRows setting in app/Config/Boost.php.';
    }

    /**
     * @return array<string, mixed>
     */
    public function inputSchema(): array
    {
        return $this->objectSchema([
            'query' => [
                'type'        => 'string',
                'description' => 'The SQL to run. Must be read-only.',
            ],
            'connection' => [
                'type'        => 'string',
                'description' => 'Database group name. Defaults to the default group.',
            ],
        ], ['query']);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        $config = BoostConfig::get();

        if (! $config->enableDatabaseQuery) {
            return ['error' => 'database_query is disabled (see enableDatabaseQuery in app/Config/Boost.php).'];
        }

        $query = trim((string) ($arguments['query'] ?? ''));

        if ($query === '') {
            return ['error' => 'A "query" argument is required.'];
        }

        if (! SqlSafety::isReadOnly($query, $config->additionalReadOnlyKeywords)) {
            return [
                'error' => 'Refused: only read-only queries are allowed '
                    .'(SELECT, SHOW, EXPLAIN, DESCRIBE, DESC, WITH ... SELECT). '
                    .'Schema changes belong in a migration.',
            ];
        }

        $connection = $arguments['connection'] ?? null;
        $connection = is_string($connection) && $connection !== '' ? $connection : null;

        try {
            $db = db_connect($connection);

            $prefix = $db->DBPrefix ?? '';

            if ($prefix !== '') {
                $query = $this->applyPrefix($query, $prefix);
            }

            $result = $db->query($query);

            if ($result === false) {
                return ['error' => 'Query failed.'];
            }

            $rows = $result->getResultArray();

            $truncated = count($rows) > $config->maxRows;

            return [
                'query'     => $query,
                'row_count' => $truncated ? $config->maxRows : count($rows),
                'truncated' => $truncated,
                'rows'      => array_slice($rows, 0, $config->maxRows),
            ];
        } catch (Throwable $e) {
            return ['error' => 'Query failed: '.$e->getMessage()];
        }
    }

    /**
     * CI4 applies DBPrefix automatically through the Query Builder but not to
     * raw SQL, so rewrite bare table names to include it — while leaving names
     * that already carry the prefix, and CTE aliases, alone.
     */
    protected function applyPrefix(string $query, string $prefix): string
    {
        $cteNames = $this->cteNames($query);

        $pattern = '/\b(FROM|JOIN|DESCRIBE|DESC)\s+((?:[`"]?\w+[`"]?\s*\.\s*)?)([`"]?)(\w+)\3/i';

        $rewritten = preg_replace_callback($pattern, static function (array $m) use ($prefix, $cteNames): string {
            [$full, $keyword, $qualifier, $quote, $table] = $m;

            if (str_starts_with($table, $prefix) || in_array($table, $cteNames, true)) {
                return $full;
            }

            return "{$keyword} {$qualifier}{$quote}{$prefix}{$table}{$quote}";
        }, $query);

        return $rewritten ?? $query;
    }

    /**
     * @return list<string>
     */
    protected function cteNames(string $query): array
    {
        if (preg_match_all('/\b(\w+)\s*(?:\([^)]*\))?\s*AS\s*\(/i', $query, $matches) === false) {
            return [];
        }

        // preg_match_all() always populates every capture-group slot (as an
        // empty array when nothing matched) once it hasn't returned false.
        return $matches[1];
    }
}
