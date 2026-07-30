<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Install\Mcp;

/**
 * Merges a single MCP server table into a TOML config file (Codex's
 * .codex/config.toml uses `[mcp_servers.<name>]` tables).
 *
 * This intentionally does not attempt to be a general TOML parser/writer.
 * It only ever touches the single `[<configKey>.<serverName>]` table it
 * owns, identified by an exact header match, so any other content a user
 * (or another tool) has written to the file is left byte-for-byte alone.
 */
class TomlFileWriter
{
    protected string $configKey = 'mcp_servers';

    public function __construct(protected string $path)
    {
    }

    public function configKey(string $key): static
    {
        $this->configKey = $key;

        return $this;
    }

    protected ?string $pendingServerName = null;

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $pendingServerConfig = null;

    /**
     * @param array<string, mixed> $serverConfig
     */
    public function addServerConfig(string $serverName, array $serverConfig): static
    {
        $this->pendingServerName   = $serverName;
        $this->pendingServerConfig = $serverConfig;

        return $this;
    }

    public function save(): bool
    {
        if ($this->pendingServerName === null || $this->pendingServerConfig === null) {
            return false;
        }

        $dir = dirname($this->path);

        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            return false;
        }

        $existing = is_file($this->path) ? (string) file_get_contents($this->path) : '';

        $header = sprintf('[%s.%s]', $this->configKey, $this->pendingServerName);
        $block  = $this->renderBlock($header, $this->pendingServerConfig);

        $updated = $this->replaceOrAppendBlock($existing, $header, $block);

        return file_put_contents($this->path, $updated) !== false;
    }

    /**
     * @param array<string, mixed> $config
     */
    protected function renderBlock(string $header, array $config): string
    {
        $lines = [$header];

        foreach ($config as $key => $value) {
            $lines[] = sprintf('%s = %s', $key, $this->renderValue($value));
        }

        return implode("\n", $lines)."\n";
    }

    protected function renderValue(mixed $value): string
    {
        if (is_array($value)) {
            // Associative arrays render as inline tables, lists as arrays.
            $isList = array_is_list($value);

            if ($isList) {
                return '['.implode(', ', array_map(fn ($v) => $this->renderValue($v), $value)).']';
            }

            $pairs = [];

            foreach ($value as $k => $v) {
                $pairs[] = sprintf('%s = %s', $k, $this->renderValue($v));
            }

            return '{ '.implode(', ', $pairs).' }';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $value).'"';
    }

    protected function replaceOrAppendBlock(string $existing, string $header, string $block): string
    {
        if ($existing === '') {
            return $block;
        }

        // Match from the header up to (but not including) the next
        // top-level "[" table header, or end of file.
        $pattern = '/^'.preg_quote($header, '/').'\s*\n(?:(?!^\[).*\n?)*/m';

        if (preg_match($pattern, $existing) === 1) {
            $replaced = preg_replace($pattern, rtrim($block)."\n", $existing, 1);

            return $replaced ?? $existing;
        }

        // Reaching this point means $existing is non-empty: the early return
        // above already handled the empty-file case.
        $separator = str_ends_with($existing, "\n") ? '' : "\n";

        if (! str_ends_with($existing, "\n\n")) {
            $separator .= "\n";
        }

        return $existing.$separator.$block;
    }
}
