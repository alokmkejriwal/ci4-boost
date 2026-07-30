<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use CodeIgniterBoost\Boost\Mcp\BaseTool;
use Throwable;

/**
 * Reads the MigrationRunner service directly instead of running
 * `spark migrate:status`, for the same stdout-safety reason as RouteList.
 */
class MigrationStatus extends BaseTool
{
    /**
     * Namespaces that never contain application migrations.
     *
     * @var list<string>
     */
    protected const IGNORED_NAMESPACES = [
        'CodeIgniter',
        'Config',
        'Kint',
        'Laminas\ZendFrameworkBridge',
        'Laminas\Escaper',
        'Psr\Log',
        'CodeIgniterBoost\Boost',
    ];

    public function name(): string
    {
        return 'migration_status';
    }

    public function description(): string
    {
        return 'List every migration discovered across all namespaces and whether it has been applied, '
            .'with the batch and timestamp for the ones that have. Check this before writing a migration '
            .'so you do not duplicate a change, and before assuming the dev database matches the files on disk.';
    }

    /**
     * @return array<string, mixed>
     */
    public function inputSchema(): array
    {
        return $this->objectSchema([
            'connection' => [
                'type'        => 'string',
                'description' => 'Database group name to read migration history from. Defaults to the default group.',
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        $group = $arguments['connection'] ?? null;
        $group = is_string($group) && $group !== '' ? $group : '';

        try {
            $runner = service('migrations');
        } catch (Throwable $e) {
            return ['error' => 'Could not load the migrations service: '.$e->getMessage()];
        }

        try {
            $namespaces = array_keys(service('autoloader')->getNamespace());
        } catch (Throwable $e) {
            return ['error' => 'Could not read namespaces: '.$e->getMessage()];
        }

        $migrations = [];
        $pending    = 0;
        $applied    = 0;

        foreach ($namespaces as $namespace) {
            if (in_array($namespace, self::IGNORED_NAMESPACES, true)) {
                continue;
            }

            try {
                $found = $runner->findNamespaceMigrations($namespace);
            } catch (Throwable) {
                continue;
            }

            if ($found === []) {
                continue;
            }

            try {
                $runner->setNamespace($namespace);
                $history = $runner->getHistory($group);
            } catch (Throwable $e) {
                $migrations[] = [
                    'namespace' => $namespace,
                    'error'     => 'Could not read migration history: '.$e->getMessage(),
                ];

                continue;
            }

            ksort($found);

            foreach ($found as $uid => $migration) {
                $row = $this->matchHistory($runner, $history, $migration);

                if ($row === null) {
                    $pending++;
                } else {
                    $applied++;
                }

                $migrations[] = [
                    'namespace'  => $namespace,
                    'version'    => $migration->version ?? (string) $uid,
                    'name'       => $migration->name ?? '',
                    'applied'    => $row !== null,
                    'batch'      => $row->batch ?? null,
                    'applied_at' => isset($row->time) ? date('Y-m-d H:i:s', (int) $row->time) : null,
                ];
            }
        }

        return [
            'total'      => count($migrations),
            'applied'    => $applied,
            'pending'    => $pending,
            'migrations' => $migrations,
        ];
    }

    /**
     * @param iterable<object> $history
     */
    protected function matchHistory(object $runner, iterable $history, object $migration): ?object
    {
        foreach ($history as $row) {
            try {
                if ($runner->getObjectUid($row) === ($migration->uid ?? null)) {
                    return $row;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }
}
