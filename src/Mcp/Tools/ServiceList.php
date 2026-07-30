<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use CodeIgniterBoost\Boost\Mcp\BaseTool;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

class ServiceList extends BaseTool
{
    /**
     * Framework plumbing that isn't a service factory.
     *
     * @var list<string>
     */
    protected const EXCLUDED = [
        '__callStatic',
        'get',
        'reset',
        'resetSingle',
        'injectMock',
        'serviceExists',
        'createRequest',
        'autoloader',
        'discoverServices',
        'buildServicesCache',
    ];

    public function name(): string
    {
        return 'service_list';
    }

    public function description(): string
    {
        return 'List every service available through service("name") or Config\\Services::name(), including '
            .'app-specific services this project registered. Use this before writing a new helper or library '
            .'to check whether the framework (or this app) already provides it.';
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        $services = [];

        foreach ($this->serviceClasses() as $class) {
            // serviceClasses() only returns classes that already passed
            // class_exists(), so ReflectionClass cannot throw here.
            $reflection = new ReflectionClass($class);

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC | ReflectionMethod::IS_STATIC) as $method) {
                $name = $method->getName();

                if (in_array($name, self::EXCLUDED, true) || str_starts_with($name, '__')) {
                    continue;
                }

                // Prefer the most-derived declaration (the app's own
                // Config\Services overriding the framework's).
                if (isset($services[$name]) && $services[$name]['declared_in'] !== 'CodeIgniter\\Config\\Services') {
                    continue;
                }

                $services[$name] = [
                    'declared_in' => $method->getDeclaringClass()->getName(),
                    'returns'     => $this->returnType($method),
                ];
            }
        }

        ksort($services);

        return [
            'service_count' => count($services),
            'services'      => $services,
        ];
    }

    /**
     * @return list<class-string>
     */
    protected function serviceClasses(): array
    {
        $classes = [];

        // The framework's base first, then the app's override, so the loop
        // above can prefer the app's declaration.
        foreach (['CodeIgniter\\Config\\Services', 'Config\\Services'] as $class) {
            if (class_exists($class)) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    protected function returnType(ReflectionMethod $method): string
    {
        $type = $method->getReturnType();

        if ($type instanceof ReflectionNamedType) {
            return ($type->allowsNull() && $type->getName() !== 'mixed' ? '?' : '').$type->getName();
        }

        return $type === null ? 'mixed' : (string) $type;
    }
}
