<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use CodeIgniterBoost\Boost\Mcp\BaseTool;
use Throwable;

class GetAbsoluteUrl extends BaseTool
{
    public function name(): string
    {
        return 'get_absolute_url';
    }

    public function description(): string
    {
        return 'Turn a relative path (e.g. "users/5/edit") into the app\'s real absolute URL using its '
            .'configured base URL. Use this so any URL you write in code or give the user is correct rather '
            .'than guessed, and to resolve a named route to a real path.';
    }

    /**
     * @return array<string, mixed>
     */
    public function inputSchema(): array
    {
        return $this->objectSchema([
            'path' => [
                'type'        => 'string',
                'description' => 'Relative path or URI segment, e.g. "api/v1/users". Empty for the base URL itself.',
            ],
            'route_name' => [
                'type'        => 'string',
                'description' => 'Optionally resolve a named route instead of a literal path.',
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        $path      = (string) ($arguments['path'] ?? '');
        $routeName = (string) ($arguments['route_name'] ?? '');

        if ($routeName !== '') {
            try {
                $resolved = route_to($routeName);
            } catch (Throwable $e) {
                return ['error' => 'Could not resolve route "'.$routeName.'": '.$e->getMessage()];
            }

            if ($resolved === false) {
                return ['error' => 'No route named "'.$routeName.'" is defined. Check route_list.'];
            }

            $path = ltrim((string) $resolved, '/');
        }

        try {
            return [
                'path' => $path,
                'url'  => base_url($path),
            ];
        } catch (Throwable $e) {
            return ['error' => 'Could not build URL: '.$e->getMessage()];
        }
    }
}
