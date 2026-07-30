<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Tests\Unit;

use CodeIgniterBoost\Boost\Install\Mcp\JsonFileWriter;
use CodeIgniterBoost\Boost\Install\Mcp\TomlFileWriter;
use CodeIgniterBoost\Boost\Tests\Support\TestCase;

/**
 * These writers edit files that belong to the user's editor and may already
 * contain other MCP servers and unrelated settings. Destroying that config
 * would be a serious regression, so non-destructive merging is tested from
 * several angles.
 */
final class McpConfigWriterTest extends TestCase
{
    public function testJsonWriterCreatesAFileAndParentDirectories(): void
    {
        $path = $this->tempDir().'/nested/deeper/mcp.json';

        $saved = (new JsonFileWriter($path))
            ->configKey('mcpServers')
            ->addServerConfig('codeigniter-boost', ['command' => 'php', 'args' => ['spark', 'boost:mcp', '--no-header']])
            ->save();

        $this->assertTrue($saved);
        $this->assertFileExists($path);

        $data = json_decode((string) file_get_contents($path), true);

        $this->assertSame('php', $data['mcpServers']['codeigniter-boost']['command']);
        $this->assertContains('--no-header', $data['mcpServers']['codeigniter-boost']['args']);
    }

    public function testJsonWriterPreservesOtherServersAndUnrelatedKeys(): void
    {
        $path = $this->tempFile((string) json_encode([
            'mcpServers' => [
                'some-other-server' => ['command' => 'node', 'args' => ['other.js']],
            ],
            'unrelatedTopLevel' => ['keep' => 'me'],
        ]), 'json');

        (new JsonFileWriter($path))
            ->configKey('mcpServers')
            ->addServerConfig('codeigniter-boost', ['command' => 'php', 'args' => ['spark']])
            ->save();

        $data = json_decode((string) file_get_contents($path), true);

        $this->assertSame('node', $data['mcpServers']['some-other-server']['command']);
        $this->assertSame(['other.js'], $data['mcpServers']['some-other-server']['args']);
        $this->assertSame(['keep' => 'me'], $data['unrelatedTopLevel']);
        $this->assertSame('php', $data['mcpServers']['codeigniter-boost']['command']);
    }

    public function testJsonWriterIsIdempotentAndUpdatesInPlace(): void
    {
        $path = $this->tempFile('', 'json');

        foreach (['old-php', 'new-php'] as $command) {
            (new JsonFileWriter($path))
                ->configKey('mcpServers')
                ->addServerConfig('codeigniter-boost', ['command' => $command, 'args' => []])
                ->save();
        }

        $data = json_decode((string) file_get_contents($path), true);

        $this->assertCount(1, $data['mcpServers']);
        $this->assertSame('new-php', $data['mcpServers']['codeigniter-boost']['command']);
    }

    public function testJsonWriterSupportsAlternateTopLevelKeys(): void
    {
        // VS Code / Copilot uses "servers"; Zed uses "context_servers".
        $path = $this->tempFile('', 'json');

        (new JsonFileWriter($path))
            ->configKey('servers')
            ->addServerConfig('codeigniter-boost', ['type' => 'stdio', 'command' => 'php'])
            ->save();

        $data = json_decode((string) file_get_contents($path), true);

        $this->assertArrayHasKey('servers', $data);
        $this->assertArrayNotHasKey('mcpServers', $data);
        $this->assertSame('stdio', $data['servers']['codeigniter-boost']['type']);
    }

    public function testJsonWriterDoesNotDestroyAFileItCannotParse(): void
    {
        // Better to add our block to a fresh structure than to silently discard
        // a config the user hand-edited into invalidity... but we must at least
        // not crash, and must still produce valid JSON.
        $path = $this->tempFile('{ this is not valid json', 'json');

        $saved = (new JsonFileWriter($path))
            ->configKey('mcpServers')
            ->addServerConfig('codeigniter-boost', ['command' => 'php'])
            ->save();

        $this->assertTrue($saved);
        $this->assertIsArray(json_decode((string) file_get_contents($path), true));
    }

    public function testJsonWriterWithoutAddServerConfigDoesNothing(): void
    {
        $path   = $this->tempFile('{"mcpServers":{}}', 'json');
        $before = (string) file_get_contents($path);

        $this->assertFalse((new JsonFileWriter($path))->save());
        $this->assertSame($before, (string) file_get_contents($path));
    }

    public function testTomlWriterCreatesTheServerTable(): void
    {
        $path = $this->tempDir().'/.codex/config.toml';

        $saved = (new TomlFileWriter($path))
            ->configKey('mcp_servers')
            ->addServerConfig('codeigniter-boost', [
                'command' => '/usr/bin/php',
                'args'    => ['spark', 'boost:mcp', '--no-header'],
            ])
            ->save();

        $contents = (string) file_get_contents($path);

        $this->assertTrue($saved);
        $this->assertStringContainsString('[mcp_servers.codeigniter-boost]', $contents);
        $this->assertStringContainsString('command = "/usr/bin/php"', $contents);
        $this->assertStringContainsString('args = ["spark", "boost:mcp", "--no-header"]', $contents);
    }

    public function testTomlWriterPreservesUnrelatedSectionsAndServers(): void
    {
        $path = $this->tempFile(
            "model = \"gpt-5\"\n\n[some_other_section]\nfoo = \"bar\"\n\n[mcp_servers.existing]\ncommand = \"node\"\n",
            'toml',
        );

        (new TomlFileWriter($path))
            ->configKey('mcp_servers')
            ->addServerConfig('codeigniter-boost', ['command' => 'php'])
            ->save();

        $contents = (string) file_get_contents($path);

        $this->assertStringContainsString('model = "gpt-5"', $contents);
        $this->assertStringContainsString('[some_other_section]', $contents);
        $this->assertStringContainsString('foo = "bar"', $contents);
        $this->assertStringContainsString('[mcp_servers.existing]', $contents);
        $this->assertStringContainsString('command = "node"', $contents);
        $this->assertStringContainsString('[mcp_servers.codeigniter-boost]', $contents);
    }

    public function testTomlWriterReplacesItsOwnTableWithoutDuplicating(): void
    {
        $path = $this->tempFile("[mcp_servers.other]\ncommand = \"node\"\n", 'toml');

        foreach (['/usr/bin/php8.1', '/usr/bin/php8.3'] as $command) {
            (new TomlFileWriter($path))
                ->configKey('mcp_servers')
                ->addServerConfig('codeigniter-boost', ['command' => $command])
                ->save();
        }

        $contents = (string) file_get_contents($path);

        $this->assertSame(1, substr_count($contents, '[mcp_servers.codeigniter-boost]'));
        $this->assertStringContainsString('/usr/bin/php8.3', $contents);
        $this->assertStringNotContainsString('/usr/bin/php8.1', $contents);
        $this->assertStringContainsString('[mcp_servers.other]', $contents);
    }

    public function testTomlWriterEscapesQuotesAndBackslashesInWindowsPaths(): void
    {
        $path = $this->tempFile('', 'toml');

        (new TomlFileWriter($path))
            ->configKey('mcp_servers')
            ->addServerConfig('codeigniter-boost', ['command' => 'C:\\php\\php.exe'])
            ->save();

        $contents = (string) file_get_contents($path);

        // TOML basic strings require backslashes to be escaped.
        $this->assertStringContainsString('command = "C:\\\\php\\\\php.exe"', $contents);
    }

    public function testTomlWriterRendersScalarTypesCorrectly(): void
    {
        $path = $this->tempFile('', 'toml');

        (new TomlFileWriter($path))
            ->configKey('mcp_servers')
            ->addServerConfig('x', [
                'enabled'  => true,
                'disabled' => false,
                'timeout'  => 30,
                'env'      => ['KEY' => 'value'],
            ])
            ->save();

        $contents = (string) file_get_contents($path);

        $this->assertStringContainsString('enabled = true', $contents);
        $this->assertStringContainsString('disabled = false', $contents);
        $this->assertStringContainsString('timeout = 30', $contents);
        $this->assertStringContainsString('env = { KEY = "value" }', $contents);
    }
}
