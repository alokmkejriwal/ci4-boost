<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Install\Agents;

class Factory
{
    /**
     * @var list<class-string<Agent>>
     */
    protected static array $agents = [
        ClaudeCode::class,
        Cursor::class,
        Codex::class,
        Antigravity::class,
        Windsurf::class,
        Zed::class,
        Copilot::class,
    ];

    /**
     * @return list<Agent>
     */
    public static function all(): array
    {
        return array_map(static fn (string $class): Agent => new $class(), self::$agents);
    }

    public static function find(string $name): ?Agent
    {
        foreach (self::all() as $agent) {
            if ($agent->name() === $name) {
                return $agent;
            }
        }

        return null;
    }

    /**
     * @return list<Agent> agents whose project markers are already present
     */
    public static function detected(string $basePath): array
    {
        return array_values(array_filter(
            self::all(),
            static fn (Agent $agent): bool => $agent->detectInProject($basePath),
        ));
    }

    /**
     * Register an additional agent class at runtime, e.g. from
     * app/Config/Events.php, so consumers can support editors this
     * package doesn't ship out of the box.
     *
     * @param class-string<Agent> $class
     */
    public static function register(string $class): void
    {
        if (! in_array($class, self::$agents, true)) {
            self::$agents[] = $class;
        }
    }
}
