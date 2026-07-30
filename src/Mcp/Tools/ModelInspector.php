<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use CodeIgniter\Model;
use CodeIgniterBoost\Boost\Mcp\BaseTool;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use Throwable;

class ModelInspector extends BaseTool
{
    /**
     * Model properties worth reporting to the agent.
     *
     * @var list<string>
     */
    protected const INSPECTED = [
        'table',
        'primaryKey',
        'returnType',
        'useSoftDeletes',
        'allowedFields',
        'useTimestamps',
        'createdField',
        'updatedField',
        'deletedField',
        'validationRules',
        'validationMessages',
        'skipValidation',
        'DBGroup',
        'useAutoIncrement',
        'protectFields',
        'beforeInsert',
        'afterInsert',
        'beforeUpdate',
        'afterUpdate',
        'beforeFind',
        'afterFind',
        'beforeDelete',
        'afterDelete',
    ];

    public function name(): string
    {
        return 'model_inspector';
    }

    public function description(): string
    {
        return 'List every Model class in the app with its table, primary key, allowed fields, validation '
            .'rules, timestamp/soft-delete settings, and registered callbacks. Read this before writing '
            .'queries or a new model so field names and validation rules match what already exists.';
    }

    /**
     * @return array<string, mixed>
     */
    public function inputSchema(): array
    {
        return $this->objectSchema([
            'filter' => [
                'type'        => 'string',
                'description' => 'Only include models whose class name contains this substring.',
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        $filter = strtolower((string) ($arguments['filter'] ?? ''));
        $models = [];

        foreach ($this->modelClasses() as $class) {
            if ($filter !== '' && ! str_contains(strtolower($class), $filter)) {
                continue;
            }

            $models[$class] = $this->describe($class);
        }

        return [
            'model_count' => count($models),
            'models'      => $models,
        ];
    }

    /**
     * @return list<class-string>
     */
    protected function modelClasses(): array
    {
        $appPath   = defined('APPPATH') ? APPPATH : null;
        $namespace = defined('APP_NAMESPACE') ? APP_NAMESPACE : 'App';

        if ($appPath === null) {
            return [];
        }

        $base = rtrim($appPath, '/\\').DIRECTORY_SEPARATOR.'Models';

        if (! is_dir($base)) {
            return [];
        }

        $classes = [];

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
            );
        } catch (Throwable) {
            return [];
        }

        foreach ($iterator as $file) {
            if (! $file->isFile() || strtolower($file->getExtension()) !== 'php') {
                continue;
            }

            $relative = substr($file->getPathname(), strlen($base));
            $relative = str_replace(['/', '\\'], '\\', $relative);
            $relative = preg_replace('/\.php$/i', '', $relative) ?? '';
            $class    = $namespace.'\\Models'.$relative;

            if (! class_exists($class)) {
                continue;
            }

            // $class has already passed class_exists() above, so
            // ReflectionClass cannot throw here.
            $reflection = new ReflectionClass($class);

            if (! $reflection->isInstantiable() || ! $reflection->isSubclassOf(Model::class)) {
                continue;
            }

            $classes[] = $class;
        }

        sort($classes);

        return $classes;
    }

    /**
     * @param class-string $class
     * @return array<string, mixed>
     */
    protected function describe(string $class): array
    {
        try {
            $reflection = new ReflectionClass($class);

            // Read defaults off the class rather than instantiating, so a model
            // whose constructor touches the database doesn't make this tool
            // fail when the DB is unreachable.
            $defaults = $reflection->getDefaultProperties();
            $data     = [];

            foreach (self::INSPECTED as $property) {
                if (! array_key_exists($property, $defaults)) {
                    continue;
                }

                $value = $defaults[$property];

                // Skip empty callback arrays to keep output compact.
                if (is_array($value) && $value === [] && str_starts_with($property, 'before')) {
                    continue;
                }

                if (is_array($value) && $value === [] && str_starts_with($property, 'after')) {
                    continue;
                }

                $data[$property] = $value;
            }

            return $data;
        } catch (Throwable $e) {
            return ['error' => 'Could not inspect: '.$e->getMessage()];
        }
    }
}
