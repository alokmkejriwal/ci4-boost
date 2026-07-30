<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use CodeIgniterBoost\Boost\Mcp\BaseTool;
use CodeIgniterBoost\Boost\Support\BoostConfig;
use CodeIgniterBoost\Boost\Support\LogFiles;

class ReadLogEntries extends BaseTool
{
    public function name(): string
    {
        return 'read_log_entries';
    }

    public function description(): string
    {
        return 'Read the most recent lines from the application log in writable/logs/. Use this to see what '
            .'actually happened during a request instead of asking the user to paste their logs. Line count '
            .'is capped by the maxLogLines setting in app/Config/Boost.php.';
    }

    /**
     * @return array<string, mixed>
     */
    public function inputSchema(): array
    {
        return $this->objectSchema([
            'lines' => [
                'type'        => 'integer',
                'description' => 'How many of the most recent lines to return. Defaults to 50.',
                'minimum'     => 1,
            ],
            'level' => [
                'type'        => 'string',
                'description' => 'Only return entries at this log level, e.g. "ERROR", "DEBUG", "INFO".',
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        $config = BoostConfig::get();

        $requested = (int) ($arguments['lines'] ?? 50);
        $lines     = max(1, min($requested, $config->maxLogLines));
        $level     = strtoupper(trim((string) ($arguments['level'] ?? '')));

        $file = LogFiles::latest();

        if ($file === null) {
            return [
                'error' => 'No log file found in '.LogFiles::directory()
                    .'. Logging may be disabled, or nothing has been logged yet.',
            ];
        }

        $all = file($file, FILE_IGNORE_NEW_LINES);

        if ($all === false) {
            return ['error' => 'Could not read '.basename($file)];
        }

        if ($level !== '') {
            $all = array_values(array_filter(
                $all,
                static fn (string $line): bool => str_starts_with($line, $level.' - ')
            ));
        }

        return [
            'file'          => basename($file),
            'total_lines'   => count($all),
            'returned'      => min($lines, count($all)),
            'lines'         => array_slice($all, -$lines),
        ];
    }
}
