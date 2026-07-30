<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use CodeIgniter\Router\DefinedRouteCollector;
use CodeIgniterBoost\Boost\Mcp\BaseTool;
use Throwable;

/**
 * Reads the RouteCollection service directly rather than shelling out to
 * `spark routes`.
 *
 * This is deliberate: CI4's CLI::write() writes straight to the STDOUT stream
 * handle, which bypasses PHP output buffering. Running the routes command
 * in-process would therefore dump an ASCII table into our JSON-RPC stream and
 * break the MCP session, while returning nothing useful. Reading the service
 * gives structured data and touches stdout not at all.
 */
class RouteList extends BaseTool
{
    public function name(): string
    {
        return 'route_list';
    }

    public function description(): string
    {
        return 'List every defined route: HTTP method, URI pattern, route name, and handler. '
            .'Check this before adding a route so you do not collide with an existing one, and to find '
            .'the controller behind a URL. Also reports whether auto-routing is enabled.';
    }

    /**
     * @return array<string, mixed>
     */
    public function inputSchema(): array
    {
        return $this->objectSchema([
            'filter' => [
                'type'        => 'string',
                'description' => 'Only include routes whose URI or handler contains this substring.',
            ],
            'method' => [
                'type'        => 'string',
                'description' => 'Only include routes for this HTTP method (get, post, put, patch, delete, cli).',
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
        $method = strtolower((string) ($arguments['method'] ?? ''));

        try {
            $collection = service('routes');
            $collection->loadRoutes();
        } catch (Throwable $e) {
            return ['error' => 'Could not load routes: '.$e->getMessage()];
        }

        try {
            $routes = $this->collectRoutes($collection);
        } catch (Throwable $e) {
            return ['error' => 'Could not collect routes: '.$e->getMessage()];
        }

        if ($method !== '') {
            $routes = array_values(array_filter(
                $routes,
                static fn (array $route): bool => strtolower($route['method']) === $method,
            ));
        }

        if ($filter !== '') {
            $routes = array_values(array_filter(
                $routes,
                static fn (array $route): bool => str_contains(strtolower($route['route']), $filter)
                    || str_contains(strtolower($route['handler']), $filter),
            ));
        }

        return [
            'auto_routing_enabled' => $this->autoRoutingEnabled($collection),
            'default_namespace'    => $this->safeCall($collection, 'getDefaultNamespace'),
            'route_count'          => count($routes),
            'routes'               => $routes,
        ];
    }

    /**
     * @return list<array{method: string, route: string, name: string, handler: string}>
     */
    protected function collectRoutes(object $collection): array
    {
        $routes = [];

        // DefinedRouteCollector gives us every explicitly defined route across
        // all verbs in one pass, including names. Available since CI4 4.3.
        if (class_exists(DefinedRouteCollector::class)) {
            $collector = new DefinedRouteCollector($collection);

            foreach ($collector->collect() as $route) {
                $routes[] = [
                    'method'  => strtoupper((string) ($route['method'] ?? '')),
                    'route'   => (string) ($route['route'] ?? ''),
                    'name'    => (string) ($route['name'] ?? ''),
                    'handler' => (string) ($route['handler'] ?? ''),
                ];
            }

            return $routes;
        }

        // Fallback for older CI4: walk the raw collection verb by verb.
        foreach (['get', 'post', 'put', 'patch', 'delete', 'options', 'head', 'cli'] as $verb) {
            foreach ($collection->getRoutes($verb) as $from => $to) {
                $routes[] = [
                    'method'  => strtoupper($verb),
                    'route'   => (string) $from,
                    'name'    => '',
                    'handler' => is_string($to) ? $to : '(closure)',
                ];
            }
        }

        return $routes;
    }

    protected function autoRoutingEnabled(object $collection): ?bool
    {
        try {
            return method_exists($collection, 'shouldAutoRoute')
                ? (bool) $collection->shouldAutoRoute()
                : null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function safeCall(object $object, string $method): ?string
    {
        try {
            return method_exists($object, $method) ? (string) $object->{$method}() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
