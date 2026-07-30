<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use Closure;
use CodeIgniter\Events\Events;
use CodeIgniterBoost\Boost\Mcp\BaseTool;
use ReflectionClass;
use ReflectionFunction;
use Throwable;

class EventList extends BaseTool
{
    public function name(): string
    {
        return 'event_list';
    }

    public function description(): string
    {
        return 'List every registered event and the listeners attached to it (Class::method, function name, '
            .'or the file/line of a closure). Use this to check whether a hook already exists before wiring '
            .'your own, and to find what currently runs on framework events like pre_system or DBQuery.';
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        try {
            // Make sure app/Config/Events.php has actually been loaded, or the
            // registry will look empty.
            Events::initialize();
        } catch (Throwable $e) {
            return ['error' => 'Could not initialize events: '.$e->getMessage()];
        }

        $names = $this->eventNames();

        if ($names === null) {
            return ['error' => 'Could not read the event registry.'];
        }

        $events = [];

        foreach ($names as $name) {
            // Events::listeners() is public and returns the callables already
            // sorted by priority, which is far safer than reinterpreting the
            // internal [sorted, priorities, callbacks] triple ourselves.
            try {
                $listeners = Events::listeners($name);
            } catch (Throwable $e) {
                $events[$name] = ['error' => $e->getMessage()];

                continue;
            }

            $events[$name] = array_map([$this, 'describeCallable'], $listeners);
        }

        return [
            'event_count' => count($events),
            'events'      => $events,
            'files'       => $this->eventFiles(),
        ];
    }

    /**
     * @return list<string>|null
     */
    protected function eventNames(): ?array
    {
        try {
            $reflection = new ReflectionClass(Events::class);
            $property   = $reflection->getProperty('listeners');
            $property->setAccessible(true);

            /** @var array<string, mixed> $listeners */
            $listeners = $property->getValue();

            return array_map('strval', array_keys($listeners));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return list<string>
     */
    protected function eventFiles(): array
    {
        try {
            return array_map(
                static fn (string $file): string => function_exists('clean_path') ? clean_path($file) : $file,
                Events::getFiles(),
            );
        } catch (Throwable) {
            return [];
        }
    }

    protected function describeCallable(mixed $callable): string
    {
        if (is_string($callable)) {
            return $callable;
        }

        if (is_array($callable) && count($callable) === 2) {
            $target = is_object($callable[0]) ? $callable[0]::class : (string) $callable[0];

            return $target.'::'.(string) $callable[1];
        }

        if ($callable instanceof Closure) {
            try {
                $reflection = new ReflectionFunction($callable);
                $file       = $reflection->getFileName();

                if ($file !== false) {
                    $file = function_exists('clean_path') ? clean_path($file) : $file;

                    return sprintf('Closure(%s:%d)', $file, $reflection->getStartLine());
                }
            } catch (Throwable) {
                // Fall through to the generic label.
            }

            return 'Closure';
        }

        if (is_object($callable)) {
            return $callable::class.'::__invoke';
        }

        return 'unknown';
    }
}
