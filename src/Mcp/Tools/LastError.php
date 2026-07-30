<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use CodeIgniterBoost\Boost\Mcp\BaseTool;
use CodeIgniterBoost\Boost\Support\LogFiles;

class LastError extends BaseTool
{
    /**
     * Log levels considered "an error worth surfacing", worst first.
     *
     * @var list<string>
     */
    protected const ERROR_LEVELS = ['EMERGENCY', 'ALERT', 'CRITICAL', 'ERROR'];

    /**
     * How many recent log files to search back through.
     */
    protected const FILES_TO_SEARCH = 7;

    public function name(): string
    {
        return 'last_error';
    }

    public function description(): string
    {
        return 'Find the most recent ERROR/CRITICAL/ALERT/EMERGENCY entry, with the stack trace that follows '
            .'it, across the last few days of logs in writable/logs/. Call this immediately after a bug is '
            .'reproduced instead of asking the user to paste a stack trace.';
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        $files = LogFiles::recent(self::FILES_TO_SEARCH);

        if ($files === []) {
            return [
                'found'   => false,
                'message' => 'No log files found in '.LogFiles::directory(),
            ];
        }

        foreach ($files as $file) {
            $lines = file($file, FILE_IGNORE_NEW_LINES);

            if ($lines === false) {
                continue;
            }

            for ($i = count($lines) - 1; $i >= 0; $i--) {
                if (! $this->isErrorLine($lines[$i])) {
                    continue;
                }

                $trace = $this->traceAfter($lines, $i);

                return [
                    'found'   => true,
                    'file'    => basename($file),
                    'line_no' => $i + 1,
                    'entry'   => $lines[$i],
                    'trace'   => $trace,
                ];
            }
        }

        return [
            'found'   => false,
            'message' => sprintf(
                'No ERROR-level or higher entries in the %d most recent log file(s).',
                count($files),
            ),
        ];
    }

    protected function isErrorLine(string $line): bool
    {
        foreach (self::ERROR_LEVELS as $level) {
            if (str_starts_with($line, $level.' - ')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Collect the continuation lines (stack trace) that belong to the entry at
     * $index, stopping at the next log entry header.
     *
     * @param list<string> $lines
     * @return list<string>
     */
    protected function traceAfter(array $lines, int $index): array
    {
        $trace = [];
        $count = count($lines);

        for ($i = $index + 1; $i < $count; $i++) {
            if (preg_match('/^[A-Z]+ - \d{4}-\d{2}-\d{2}/', $lines[$i]) === 1) {
                break;
            }

            $trace[] = $lines[$i];
        }

        return $trace;
    }
}
