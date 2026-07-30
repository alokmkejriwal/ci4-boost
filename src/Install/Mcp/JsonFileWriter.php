<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Install\Mcp;

/**
 * Merges a single MCP server entry into a JSON config file (.mcp.json,
 * .cursor/mcp.json, .vscode/mcp.json, ...) without disturbing any other
 * servers or keys the file already contains.
 */
class JsonFileWriter
{
    protected string $configKey = 'mcpServers';

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $pending = null;

    public function __construct(protected string $path)
    {
    }

    public function configKey(string $key): static
    {
        $this->configKey = $key;

        return $this;
    }

    /**
     * @param array<string, mixed> $serverConfig
     */
    public function addServerConfig(string $serverName, array $serverConfig): static
    {
        $data = $this->read();

        if (! isset($data[$this->configKey]) || ! is_array($data[$this->configKey])) {
            $data[$this->configKey] = [];
        }

        $data[$this->configKey][$serverName] = $serverConfig;

        $this->pending = $data;

        return $this;
    }

    public function save(): bool
    {
        if ($this->pending === null) {
            return false;
        }

        $dir = dirname($this->path);

        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            return false;
        }

        $json = json_encode($this->pending, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($json === false) {
            return false;
        }

        return file_put_contents($this->path, $json.PHP_EOL) !== false;
    }

    /**
     * @return array<string, mixed>
     */
    protected function read(): array
    {
        if (! is_file($this->path)) {
            return [];
        }

        $contents = file_get_contents($this->path);

        if ($contents === false || trim($contents) === '') {
            return [];
        }

        $decoded = json_decode($contents, true);

        return is_array($decoded) ? $decoded : [];
    }
}
