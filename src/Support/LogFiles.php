<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Support;

/**
 * Locates CodeIgniter's log files (writable/logs/log-YYYY-MM-DD.log).
 */
class LogFiles
{
    public static function directory(): string
    {
        $writePath = defined('WRITEPATH')
            ? WRITEPATH
            : rtrim(getcwd() ?: '.', '/\\').DIRECTORY_SEPARATOR.'writable'.DIRECTORY_SEPARATOR;

        return rtrim($writePath, '/\\').DIRECTORY_SEPARATOR.'logs';
    }

    /**
     * All log files, newest first.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        $dir = self::directory();

        if (! is_dir($dir)) {
            return [];
        }

        $files = glob($dir.DIRECTORY_SEPARATOR.'log-*.log') ?: [];

        // Sort by filename descending rather than mtime: filenames are
        // ISO-dated so this is stable, and mtime can be misleading when files
        // are copied between environments.
        // rsort() already reindexes with sequential integer keys.
        rsort($files, SORT_STRING);

        return $files;
    }

    public static function latest(): ?string
    {
        return self::all()[0] ?? null;
    }

    /**
     * The N newest log files.
     *
     * @return list<string>
     */
    public static function recent(int $count): array
    {
        return array_slice(self::all(), 0, max(1, $count));
    }
}
