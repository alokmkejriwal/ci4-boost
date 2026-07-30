<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Tests\Unit;

use CodeIgniterBoost\Boost\Mcp\Server;
use CodeIgniterBoost\Boost\Mcp\ToolRegistry;
use CodeIgniterBoost\Boost\Tests\Support\FakeTool;
use CodeIgniterBoost\Boost\Tests\Support\TestCase;

/**
 * Exercises the JSON-RPC / MCP protocol layer. This is the code an editor talks
 * to directly, so a regression here means "server disconnected" with no
 * explanation — it gets the most coverage in the suite.
 */
final class ServerTest extends TestCase
{
    private function server(FakeTool ...$tools): Server
    {
        $registry = new ToolRegistry();

        foreach ($tools === [] ? [new FakeTool()] : $tools as $tool) {
            $registry->add($tool);
        }

        return new Server($registry, 'codeigniter-boost', '1.2.3');
    }

    /**
     * @param array<string, mixed> $message
     * @return array<string, mixed>|null
     */
    private function send(Server $server, array $message): ?array
    {
        return $server->handleLine((string) json_encode($message));
    }

    public function testInitializeEchoesASupportedProtocolVersion(): void
    {
        $response = $this->send($this->server(), [
            'jsonrpc' => '2.0',
            'id'      => 1,
            'method'  => 'initialize',
            'params'  => ['protocolVersion' => '2025-03-26'],
        ]);

        $this->assertIsArray($response);
        $this->assertSame('2.0', $response['jsonrpc']);
        $this->assertSame(1, $response['id']);
        $this->assertSame('2025-03-26', $response['result']['protocolVersion']);
        $this->assertSame('codeigniter-boost', $response['result']['serverInfo']['name']);
        $this->assertSame('1.2.3', $response['result']['serverInfo']['version']);
        $this->assertArrayHasKey('tools', $response['result']['capabilities']);
    }

    public function testInitializeFallsBackToNewestVersionForUnknownRequest(): void
    {
        $response = $this->send($this->server(), [
            'jsonrpc' => '2.0',
            'id'      => 1,
            'method'  => 'initialize',
            'params'  => ['protocolVersion' => '1999-01-01'],
        ]);

        $this->assertSame(
            Server::SUPPORTED_PROTOCOL_VERSIONS[0],
            $response['result']['protocolVersion'],
        );
    }

    public function testInitializeWorksWithNoParamsAtAll(): void
    {
        $response = $this->send($this->server(), [
            'jsonrpc' => '2.0',
            'id'      => 1,
            'method'  => 'initialize',
        ]);

        $this->assertArrayHasKey('result', $response);
        $this->assertSame(Server::SUPPORTED_PROTOCOL_VERSIONS[0], $response['result']['protocolVersion']);
    }

    public function testNotificationsAreNeverAnswered(): void
    {
        foreach (['notifications/initialized', 'notifications/cancelled'] as $method) {
            $this->assertNull(
                $this->send($this->server(), ['jsonrpc' => '2.0', 'method' => $method]),
                $method.' must not produce a response',
            );
        }
    }

    public function testUnknownNotificationIsSilentlyIgnored(): void
    {
        // A notification has no id, so even an unknown method must not get an
        // error reply — replying to a notification is a protocol violation.
        $this->assertNull($this->send($this->server(), [
            'jsonrpc' => '2.0',
            'method'  => 'notifications/somethingNew',
        ]));
    }

    public function testToolsListAdvertisesEveryToolWithSchemaAndAnnotations(): void
    {
        $response = $this->send(
            $this->server(new FakeTool('alpha'), new FakeTool('beta', readOnly: false)),
            ['jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/list'],
        );

        $tools = $response['result']['tools'];

        $this->assertCount(2, $tools);
        $this->assertSame('alpha', $tools[0]['name']);
        $this->assertSame('object', $tools[0]['inputSchema']['type']);
        $this->assertTrue($tools[0]['annotations']['readOnlyHint']);
        $this->assertFalse($tools[1]['annotations']['readOnlyHint']);
    }

    public function testToolsListIsAJsonList(): void
    {
        // Clients expect a JSON array here. If the registry ever leaked string
        // keys through, json_encode would emit an object and clients would
        // reject the response.
        $response = $this->send(
            $this->server(new FakeTool('alpha'), new FakeTool('beta')),
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'],
        );

        $this->assertTrue(array_is_list($response['result']['tools']));
        $this->assertStringContainsString('"tools":[', (string) json_encode($response['result']));
    }

    public function testToolsCallReturnsTextContent(): void
    {
        $response = $this->send($this->server(new FakeTool('alpha', ['answer' => 42])), [
            'jsonrpc' => '2.0',
            'id'      => 3,
            'method'  => 'tools/call',
            'params'  => ['name' => 'alpha', 'arguments' => []],
        ]);

        $content = $response['result']['content'];

        $this->assertCount(1, $content);
        $this->assertSame('text', $content[0]['type']);
        $this->assertStringContainsString('"answer": 42', $content[0]['text']);
        $this->assertFalse($response['result']['isError']);
    }

    public function testToolsCallPassesArgumentsThrough(): void
    {
        $tool = new FakeTool('alpha');

        $this->send($this->server($tool), [
            'jsonrpc' => '2.0',
            'id'      => 3,
            'method'  => 'tools/call',
            'params'  => ['name' => 'alpha', 'arguments' => ['filter' => 'users', 'summary' => true]],
        ]);

        $this->assertCount(1, $tool->calls);
        $this->assertSame(['filter' => 'users', 'summary' => true], $tool->calls[0]);
    }

    public function testToolsCallToleratesMissingArguments(): void
    {
        $tool = new FakeTool('alpha');

        $response = $this->send($this->server($tool), [
            'jsonrpc' => '2.0',
            'id'      => 3,
            'method'  => 'tools/call',
            'params'  => ['name' => 'alpha'],
        ]);

        $this->assertSame([], $tool->calls[0]);
        $this->assertFalse($response['result']['isError']);
    }

    public function testToolThatThrowsBecomesAnIsErrorResultNotATransportError(): void
    {
        // The spec wants tool failures reported in-band so the agent can read
        // the message and adapt, rather than as a JSON-RPC error.
        $response = $this->send($this->server(new FakeTool('alpha', shouldThrow: true)), [
            'jsonrpc' => '2.0',
            'id'      => 4,
            'method'  => 'tools/call',
            'params'  => ['name' => 'alpha'],
        ]);

        $this->assertArrayHasKey('result', $response);
        $this->assertArrayNotHasKey('error', $response);
        $this->assertTrue($response['result']['isError']);
        $this->assertStringContainsString('fake tool exploded', $response['result']['content'][0]['text']);
    }

    public function testToolReturningAnErrorKeyIsFlaggedAsError(): void
    {
        $response = $this->send($this->server(new FakeTool('alpha', ['error' => 'nope'])), [
            'jsonrpc' => '2.0',
            'id'      => 4,
            'method'  => 'tools/call',
            'params'  => ['name' => 'alpha'],
        ]);

        $this->assertTrue($response['result']['isError']);
    }

    public function testUnknownToolIsInvalidParams(): void
    {
        $response = $this->send($this->server(), [
            'jsonrpc' => '2.0',
            'id'      => 5,
            'method'  => 'tools/call',
            'params'  => ['name' => 'does_not_exist'],
        ]);

        $this->assertSame(Server::ERROR_INVALID_PARAMS, $response['error']['code']);
        $this->assertStringContainsString('does_not_exist', $response['error']['message']);
    }

    public function testToolsCallWithoutANameIsInvalidParams(): void
    {
        $response = $this->send($this->server(), [
            'jsonrpc' => '2.0',
            'id'      => 5,
            'method'  => 'tools/call',
            'params'  => [],
        ]);

        $this->assertSame(Server::ERROR_INVALID_PARAMS, $response['error']['code']);
    }

    public function testUnknownMethodWithIdIsMethodNotFound(): void
    {
        $response = $this->send($this->server(), [
            'jsonrpc' => '2.0',
            'id'      => 6,
            'method'  => 'nonsense/method',
        ]);

        $this->assertSame(Server::ERROR_METHOD_NOT_FOUND, $response['error']['code']);
        $this->assertSame(6, $response['id']);
    }

    public function testMalformedJsonIsAParseError(): void
    {
        $response = $this->server()->handleLine('{not json at all');

        $this->assertSame(Server::ERROR_PARSE, $response['error']['code']);
        $this->assertNull($response['id']);
    }

    public function testRequestWithoutAMethodIsInvalidRequest(): void
    {
        $response = $this->send($this->server(), ['jsonrpc' => '2.0', 'id' => 9]);

        $this->assertSame(Server::ERROR_INVALID_REQUEST, $response['error']['code']);
    }

    public function testPingReturnsAnEmptyResult(): void
    {
        $response = $this->send($this->server(), ['jsonrpc' => '2.0', 'id' => 10, 'method' => 'ping']);

        $this->assertArrayHasKey('result', $response);
        // Must serialize as {} rather than [], which some clients reject.
        $this->assertStringContainsString('"result":{}', (string) json_encode($response));
    }

    public function testResourcesAndPromptsListReturnEmptyCollections(): void
    {
        // We declare no resources/prompts capability, but some clients probe
        // these anyway; answering with an empty list is friendlier than an error.
        $resources = $this->send($this->server(), ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'resources/list']);
        $prompts   = $this->send($this->server(), ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'prompts/list']);

        $this->assertSame([], $resources['result']['resources']);
        $this->assertSame([], $prompts['result']['prompts']);
    }

    public function testBatchRequestsReturnOneResponsePerRequest(): void
    {
        $response = $this->server()->handleLine((string) json_encode([
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'],
            ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
            ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'],
        ]));

        $this->assertArrayHasKey('__batch', $response);
        // The notification in the middle contributes no response.
        $this->assertCount(2, $response['__batch']);
        $this->assertSame(1, $response['__batch'][0]['id']);
        $this->assertSame(2, $response['__batch'][1]['id']);
    }

    public function testBatchOfOnlyNotificationsProducesNoResponse(): void
    {
        $response = $this->server()->handleLine((string) json_encode([
            ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
        ]));

        $this->assertNull($response);
    }

    public function testFullHandshakeOverRealStreams(): void
    {
        // End-to-end through listen(): real stream handles, newline-delimited
        // framing, one JSON object per line and nothing else on stdout.
        $input = fopen('php://memory', 'r+');
        fwrite($input, (string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => []])."\n");
        fwrite($input, (string) json_encode(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])."\n");
        fwrite($input, (string) json_encode(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'])."\n");
        fwrite($input, (string) json_encode(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'alpha']])."\n");
        rewind($input);

        $output = fopen('php://memory', 'r+');
        $errors = fopen('php://memory', 'r+');

        $exit = $this->server(new FakeTool('alpha'))
            ->withStreams($input, $output, $errors)
            ->listen();

        rewind($output);
        $raw = (string) stream_get_contents($output);

        $this->assertSame(0, $exit);

        $lines = array_values(array_filter(explode("\n", $raw), static fn ($l): bool => trim($l) !== ''));

        // Three requests, one notification -> exactly three responses.
        $this->assertCount(3, $lines);

        foreach ($lines as $line) {
            $decoded = json_decode($line, true);
            $this->assertIsArray($decoded, 'Every stdout line must be a standalone JSON object: '.$line);
            $this->assertSame('2.0', $decoded['jsonrpc']);
        }

        $this->assertSame(1, json_decode($lines[0], true)['id']);
        $this->assertSame(2, json_decode($lines[1], true)['id']);
        $this->assertSame(3, json_decode($lines[2], true)['id']);

        fclose($input);
        fclose($output);
        fclose($errors);
    }

    public function testBlankLinesInInputAreSkipped(): void
    {
        $input = fopen('php://memory', 'r+');
        fwrite($input, "\n\n".(string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])."\n\n");
        rewind($input);

        $output = fopen('php://memory', 'r+');
        $errors = fopen('php://memory', 'r+');

        $this->server()->withStreams($input, $output, $errors)->listen();

        rewind($output);
        $lines = array_values(array_filter(explode("\n", (string) stream_get_contents($output)), static fn ($l): bool => trim($l) !== ''));

        $this->assertCount(1, $lines);

        fclose($input);
        fclose($output);
        fclose($errors);
    }

    public function testToolErrorsAreLoggedToStderrNotStdout(): void
    {
        $input = fopen('php://memory', 'r+');
        fwrite($input, (string) json_encode([
            'jsonrpc' => '2.0',
            'id'      => 1,
            'method'  => 'tools/call',
            'params'  => ['name' => 'alpha'],
        ])."\n");
        rewind($input);

        $output = fopen('php://memory', 'r+');
        $errors = fopen('php://memory', 'r+');

        $this->server(new FakeTool('alpha', shouldThrow: true))
            ->withStreams($input, $output, $errors)
            ->listen();

        rewind($output);
        rewind($errors);

        $stdout = (string) stream_get_contents($output);
        $stderr = (string) stream_get_contents($errors);

        // stdout must remain pure protocol; the diagnostic goes to stderr.
        $this->assertCount(
            1,
            array_values(array_filter(explode("\n", $stdout), static fn ($l): bool => trim($l) !== '')),
        );
        $this->assertStringContainsString('fake tool exploded', $stderr);
        $this->assertStringContainsString('[codeigniter-boost]', $stderr);

        fclose($input);
        fclose($output);
        fclose($errors);
    }
}
