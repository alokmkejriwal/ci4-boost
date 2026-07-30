<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use CodeIgniter\CodeIgniter;
use CodeIgniterBoost\Boost\Mcp\BaseTool;
use Throwable;

class ApplicationInfo extends BaseTool
{
    public function name(): string
    {
        return 'application_info';
    }

    public function description(): string
    {
        return 'Get PHP version, CodeIgniter version, environment, base URL, default database driver, '
            .'and every installed Composer package with its version. Call this once at the start of a '
            .'session and use the package/version data to write code compatible with what is actually '
            .'installed, rather than assuming.';
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        return [
            'php_version'         => PHP_VERSION,
            'codeigniter_version' => class_exists(CodeIgniter::class) ? CodeIgniter::CI_VERSION : 'unknown',
            'environment'         => defined('ENVIRONMENT') ? ENVIRONMENT : 'unknown',
            'base_url'            => $this->baseUrl(),
            'timezone'            => date_default_timezone_get(),
            'database_driver'     => $this->defaultDbDriver(),
            'packages'            => $this->composerPackages(),
        ];
    }

    protected function baseUrl(): ?string
    {
        try {
            return function_exists('base_url') ? base_url() : null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function defaultDbDriver(): ?string
    {
        try {
            $config = config('Database');

            if (! is_object($config)) {
                return null;
            }

            $default = $config->defaultGroup ?? 'default';
            $group   = $config->{$default} ?? null;

            return is_array($group) ? ($group['DBDriver'] ?? null) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return list<array{name: string, version: string}>
     */
    protected function composerPackages(): array
    {
        $lockFile = $this->rootPath().'composer.lock';

        if (! is_file($lockFile)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($lockFile), true);

        if (! is_array($data)) {
            return [];
        }

        $packages = [];

        foreach (array_merge($data['packages'] ?? [], $data['packages-dev'] ?? []) as $package) {
            if (! isset($package['name'], $package['version'])) {
                continue;
            }

            $packages[] = [
                'name'    => (string) $package['name'],
                'version' => (string) $package['version'],
            ];
        }

        usort($packages, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $packages;
    }

    protected function rootPath(): string
    {
        return defined('ROOTPATH') ? ROOTPATH : rtrim(getcwd() ?: '.', '/\\').DIRECTORY_SEPARATOR;
    }
}
