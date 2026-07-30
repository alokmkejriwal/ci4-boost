<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use CodeIgniterBoost\Boost\Mcp\BaseTool;

class DatabaseConnections extends BaseTool
{
    /**
     * Config keys whose values must never be echoed back to the agent.
     */
    protected const SECRET_KEYS = ['password', 'pass', 'DSN'];

    public function name(): string
    {
        return 'database_connections';
    }

    public function description(): string
    {
        return 'List every database connection group configured in app/Config/Database.php — hostname, '
            .'database name, driver, port, table prefix — and which group is the default. Credentials are '
            .'redacted. Use this to learn the correct group name to pass to other database tools.';
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        $config = config('Database');

        if (! is_object($config)) {
            return ['error' => 'app/Config/Database.php could not be loaded.'];
        }

        $groups = [];

        foreach (get_object_vars($config) as $name => $value) {
            if (! is_array($value) || ! isset($value['DBDriver'])) {
                continue;
            }

            $groups[$name] = $this->redact($value);
        }

        return [
            'default' => $config->defaultGroup ?? 'default',
            'groups'  => $groups,
        ];
    }

    /**
     * @param array<string, mixed> $group
     * @return array<string, mixed>
     */
    protected function redact(array $group): array
    {
        foreach (self::SECRET_KEYS as $key) {
            if (array_key_exists($key, $group) && $group[$key] !== '' && $group[$key] !== null) {
                $group[$key] = '(redacted)';
            }
        }

        return $group;
    }
}
