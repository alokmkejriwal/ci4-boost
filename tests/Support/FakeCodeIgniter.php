<?php

declare(strict_types=1);

/**
 * A deliberately small stand-in for a booted CodeIgniter application.
 *
 * Purpose and limits, stated plainly: this proves the tool classes' own logic —
 * argument handling, error paths, output shape, secret redaction, and that
 * every result is JSON-encodable. It does NOT prove compatibility with the real
 * framework's APIs; that was established by reading CodeIgniter's source, and
 * ultimately needs a real application to confirm (see `php spark boost:doctor`).
 *
 * Only loaded when the real framework is absent, so it can never shadow it.
 */

if (class_exists(\CodeIgniter\CodeIgniter::class) || defined('BOOST_FAKE_CI4')) {
    return;
}

define('BOOST_FAKE_CI4', true);

// ---------------------------------------------------------------------------
// Fixture config objects
// ---------------------------------------------------------------------------

final class BoostFakeConfigRegistry
{
    /**
     * @var array<string, object>
     */
    public static array $configs = [];

    /**
     * @var array<string, object>
     */
    public static array $services = [];

    public static ?object $db = null;

    public static function reset(): void
    {
        self::$configs  = [];
        self::$services = [];
        self::$db       = null;
    }
}

/**
 * A fake database connection exposing the subset of CodeIgniter's
 * BaseConnection surface the database tools actually use.
 */
final class BoostFakeConnection
{
    public string $DBDriver = 'MySQLi';

    public string $DBPrefix = '';

    /**
     * @var list<string>
     */
    public array $tables = ['users', 'orders', 'order_items'];

    /**
     * @var list<array<string, mixed>>
     */
    public array $rows = [];

    public bool $failOnQuery = false;

    public bool $failOnListTables = false;

    /**
     * @var list<string>
     */
    public array $executedQueries = [];

    public function getDatabase(): string
    {
        return 'fake_app_db';
    }

    public function getPlatform(): string
    {
        return 'MySQLi';
    }

    public function initialize(): void
    {
    }

    /**
     * @return list<string>
     */
    public function listTables(): array
    {
        if ($this->failOnListTables) {
            throw new RuntimeException('Access denied for user');
        }

        return $this->tables;
    }

    /**
     * @return list<object>
     */
    public function getFieldData(string $table): array
    {
        return [
            (object) ['name' => 'id', 'type' => 'int', 'nullable' => false, 'primary_key' => 1],
            (object) ['name' => 'email', 'type' => 'varchar', 'max_length' => 255, 'nullable' => false],
            (object) ['name' => 'created_at', 'type' => 'datetime', 'nullable' => true],
        ];
    }

    /**
     * @return list<object>
     */
    public function getIndexData(string $table): array
    {
        return [
            (object) ['name' => 'PRIMARY', 'fields' => ['id'], 'type' => 'PRIMARY'],
            (object) ['name' => 'email_unique', 'fields' => ['email'], 'type' => 'UNIQUE'],
        ];
    }

    /**
     * @return list<object>
     */
    public function getForeignKeyData(string $table): array
    {
        if ($table !== 'order_items') {
            return [];
        }

        return [
            (object) [
                'constraint_name'    => 'order_items_order_id_foreign',
                'column_name'        => ['order_id'],
                'foreign_table_name' => 'orders',
            ],
        ];
    }

    public function query(string $sql): object
    {
        $this->executedQueries[] = $sql;

        if ($this->failOnQuery) {
            throw new RuntimeException('Table does not exist');
        }

        $rows = $this->rows;

        return new class($rows) {
            /**
             * @param list<array<string, mixed>> $rows
             */
            public function __construct(private array $rows)
            {
            }

            /**
             * @return list<array<string, mixed>>
             */
            public function getResultArray(): array
            {
                return $this->rows;
            }
        };
    }
}

// ---------------------------------------------------------------------------
// Global helpers the tools call
// ---------------------------------------------------------------------------

// Real Config\* classes extending BaseConfig. These must be genuine classes
// rather than anonymous objects, because ConfigDump deliberately refuses to
// read anything that isn't a Config\* class extending BaseConfig — a guard that
// should be exercised, not bypassed.
require __DIR__.'/FakeConfigClasses.php';

if (! function_exists('config')) {
    function config(string $name, bool $getShared = true): ?object
    {
        $short = str_contains($name, '\\') ? substr($name, (int) strrpos($name, '\\') + 1) : $name;

        return BoostFakeConfigRegistry::$configs[$short] ?? null;
    }
}

if (! function_exists('service')) {
    function service(string $name, ...$params): ?object
    {
        return BoostFakeConfigRegistry::$services[$name] ?? null;
    }
}

if (! function_exists('db_connect')) {
    function db_connect($group = null, bool $getShared = true): object
    {
        if (BoostFakeConfigRegistry::$db === null) {
            throw new RuntimeException('No database configured');
        }

        return BoostFakeConfigRegistry::$db;
    }
}

if (! function_exists('base_url')) {
    function base_url(string $path = ''): string
    {
        return 'https://example.test/'.ltrim($path, '/');
    }
}

if (! function_exists('route_to')) {
    function route_to(string $name, ...$params)
    {
        return $name === 'user.show' ? 'users/1' : false;
    }
}

if (! function_exists('clean_path')) {
    function clean_path(string $path): string
    {
        return $path;
    }
}

if (! defined('EXIT_SUCCESS')) {
    define('EXIT_SUCCESS', 0);
}

if (! defined('EXIT_ERROR')) {
    define('EXIT_ERROR', 1);
}
