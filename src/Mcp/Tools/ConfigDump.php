<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use CodeIgniter\Config\BaseConfig;
use CodeIgniterBoost\Boost\Mcp\BaseTool;
use CodeIgniterBoost\Boost\Support\Redactor;
use Throwable;

class ConfigDump extends BaseTool
{
    public function name(): string
    {
        return 'config_dump';
    }

    public function description(): string
    {
        return 'Dump the public properties of one app/Config class as JSON — e.g. name="App" reads '
            .'app/Config/App.php, name="Email" reads Email.php. Use this to read real configured values '
            .'instead of assuming defaults. Secrets (passwords, keys, tokens, DSNs) are redacted, and only '
            .'classes in the Config namespace extending BaseConfig can be read.';
    }

    /**
     * @return array<string, mixed>
     */
    public function inputSchema(): array
    {
        return $this->objectSchema([
            'name' => [
                'type'        => 'string',
                'description' => 'Short config class name without the Config\\ prefix, e.g. "App", "Email", "Cache".',
            ],
        ], ['name']);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        $name = (string) ($arguments['name'] ?? '');

        // Only a bare class name is ever accepted: no namespace separators, no
        // traversal. This keeps the tool from being coaxed into loading
        // arbitrary classes outside the app's Config namespace.
        $name = preg_replace('/[^A-Za-z0-9_]/', '', $name) ?? '';

        if ($name === '') {
            return ['error' => 'A "name" argument is required, e.g. "App".'];
        }

        $class = 'Config\\'.$name;

        if (! class_exists($class)) {
            return ['error' => "Config\\{$name} does not exist in this project."];
        }

        if (! is_subclass_of($class, BaseConfig::class)) {
            return ['error' => "Config\\{$name} does not extend CodeIgniter\\Config\\BaseConfig, refusing to read it."];
        }

        try {
            $config = config($name);
        } catch (Throwable $e) {
            return ['error' => 'Could not load config: '.$e->getMessage()];
        }

        if (! is_object($config)) {
            return ['error' => "Config\\{$name} could not be instantiated."];
        }

        return [
            'class'  => $class,
            'values' => Redactor::redactArray(get_object_vars($config)),
        ];
    }
}
