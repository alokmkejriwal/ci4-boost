<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp;

use CodeIgniterBoost\Boost\Mcp\Contracts\ToolInterface;
use Throwable;

/**
 * A minimal, dependency-free MCP server speaking JSON-RPC 2.0 over stdio.
 *
 * MCP's stdio transport is newline-delimited JSON: one JSON-RPC message per
 * line on stdin, one per line on stdout. Nothing else may ever be written to
 * stdout or the stream is corrupted and the client disconnects.
 *
 * We implement this ourselves rather than pulling in a third-party MCP SDK so
 * the package has zero runtime dependencies beyond CodeIgniter itself — which
 * keeps it installable on shared hosting and keeps the protocol surface small
 * enough to test exhaustively.
 */
class Server
{
    /**
     * Protocol revisions this server knows how to speak, newest first.
     *
     * @var list<string>
     */
    public const SUPPORTED_PROTOCOL_VERSIONS = [
        '2025-06-18',
        '2025-03-26',
        '2024-11-05',
    ];

    public const JSONRPC_VERSION = '2.0';

    // JSON-RPC 2.0 reserved error codes.
    public const ERROR_PARSE            = -32700;
    public const ERROR_INVALID_REQUEST  = -32600;
    public const ERROR_METHOD_NOT_FOUND = -32601;
    public const ERROR_INVALID_PARAMS   = -32602;
    public const ERROR_INTERNAL         = -32603;

    /**
     * @var resource|null
     */
    protected $input;

    /**
     * @var resource|null
     */
    protected $output;

    /**
     * @var resource|null
     */
    protected $errorOutput;

    protected bool $shouldStop = false;

    public function __construct(
        protected ToolRegistry $tools,
        protected string $serverName = 'codeigniter-boost',
        protected string $serverVersion = 'dev',
    ) {
    }

    /**
     * @param resource $input
     * @param resource $output
     * @param resource $errorOutput
     */
    public function withStreams($input, $output, $errorOutput): static
    {
        $this->input       = $input;
        $this->output      = $output;
        $this->errorOutput = $errorOutput;

        return $this;
    }

    /**
     * Read and dispatch messages until stdin closes.
     */
    public function listen(): int
    {
        if (! is_resource($this->input) || ! is_resource($this->output)) {
            throw new \RuntimeException('Call withStreams() before listen().');
        }

        while (! $this->shouldStop) {
            $line = fgets($this->input);

            if ($line === false) {
                break; // EOF: the client went away.
            }

            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $response = $this->handleLine($line);

            if ($response !== null) {
                $this->send($response);
            }
        }

        return 0;
    }

    /**
     * Handle one raw line of input, returning the response to write back, or
     * null when the message was a notification (no reply expected).
     *
     * Exposed separately from listen() so the whole protocol layer can be
     * tested without real pipes.
     *
     * @return array<string, mixed>|null
     */
    public function handleLine(string $line): ?array
    {
        $message = json_decode($line, true);

        if (! is_array($message)) {
            return $this->errorResponse(null, self::ERROR_PARSE, 'Parse error: invalid JSON.');
        }

        // Batches: an array of messages rather than a single object.
        if (array_is_list($message)) {
            $responses = [];

            foreach ($message as $single) {
                if (! is_array($single)) {
                    $responses[] = $this->errorResponse(null, self::ERROR_INVALID_REQUEST, 'Invalid request.');

                    continue;
                }

                $response = $this->dispatch($single);

                if ($response !== null) {
                    $responses[] = $response;
                }
            }

            // An all-notification batch gets no reply at all.
            return $responses === [] ? null : ['__batch' => $responses];
        }

        return $this->dispatch($message);
    }

    /**
     * @param array<string, mixed> $message
     * @return array<string, mixed>|null
     */
    protected function dispatch(array $message): ?array
    {
        $id     = $message['id'] ?? null;
        $method = $message['method'] ?? null;
        $params = $message['params'] ?? [];

        if (! is_string($method) || $method === '') {
            return $id === null
                ? null
                : $this->errorResponse($id, self::ERROR_INVALID_REQUEST, 'Invalid request: missing method.');
        }

        if (! is_array($params)) {
            $params = [];
        }

        // Notifications have no id and must never be answered.
        $isNotification = ! array_key_exists('id', $message) || $id === null;

        try {
            switch ($method) {
                case 'initialize':
                    $result = $this->handleInitialize($params);
                    break;

                case 'tools/list':
                    $result = $this->handleToolsList();
                    break;

                case 'tools/call':
                    $result = $this->handleToolsCall($params);
                    break;

                case 'ping':
                    $result = new \stdClass();
                    break;

                case 'notifications/initialized':
                case 'notifications/cancelled':
                    return null;

                case 'resources/list':
                    $result = ['resources' => []];
                    break;

                case 'prompts/list':
                    $result = ['prompts' => []];
                    break;

                default:
                    return $isNotification
                        ? null
                        : $this->errorResponse($id, self::ERROR_METHOD_NOT_FOUND, "Method not found: {$method}");
            }
        } catch (InvalidParamsException $e) {
            return $isNotification ? null : $this->errorResponse($id, self::ERROR_INVALID_PARAMS, $e->getMessage());
        } catch (Throwable $e) {
            $this->logError($e);

            return $isNotification ? null : $this->errorResponse($id, self::ERROR_INTERNAL, $e->getMessage());
        }

        if ($isNotification) {
            return null;
        }

        return [
            'jsonrpc' => self::JSONRPC_VERSION,
            'id'      => $id,
            'result'  => $result,
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    protected function handleInitialize(array $params): array
    {
        $requested = $params['protocolVersion'] ?? null;

        // Echo the client's version when we understand it, otherwise offer
        // our newest. This is what the spec asks for and keeps us compatible
        // with clients that pin an older revision.
        $version = is_string($requested) && in_array($requested, self::SUPPORTED_PROTOCOL_VERSIONS, true)
            ? $requested
            : self::SUPPORTED_PROTOCOL_VERSIONS[0];

        return [
            'protocolVersion' => $version,
            'capabilities'    => [
                'tools' => new \stdClass(),
            ],
            'serverInfo' => [
                'name'    => $this->serverName,
                'version' => $this->serverVersion,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function handleToolsList(): array
    {
        $tools = [];

        foreach ($this->tools->all() as $tool) {
            $tools[] = [
                'name'        => $tool->name(),
                'description' => $tool->description(),
                'inputSchema' => $tool->inputSchema(),
                'annotations' => [
                    'readOnlyHint' => $tool->isReadOnly(),
                ],
            ];
        }

        return ['tools' => $tools];
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    protected function handleToolsCall(array $params): array
    {
        $name = $params['name'] ?? null;

        if (! is_string($name) || $name === '') {
            throw new InvalidParamsException('tools/call requires a "name" parameter.');
        }

        $tool = $this->tools->find($name);

        if (! $tool instanceof ToolInterface) {
            throw new InvalidParamsException("Unknown tool: {$name}");
        }

        $arguments = $params['arguments'] ?? [];

        if (! is_array($arguments)) {
            $arguments = [];
        }

        try {
            $result = $tool->handle($arguments);
        } catch (Throwable $e) {
            $this->logError($e);

            // Tool failures are reported as a successful JSON-RPC response
            // carrying isError, per the MCP spec, so the agent can read the
            // message and adapt rather than seeing a transport-level error.
            return $this->toolResult('Error: '.$e->getMessage(), true);
        }

        // isset() already excludes a null 'error' value, so there is no
        // separate null case left to check for.
        $isError = is_array($result) && isset($result['error']);

        return $this->toolResult($this->stringifyResult($result), $isError);
    }

    /**
     * @param array<string, mixed>|string $result
     */
    protected function stringifyResult($result): string
    {
        if (is_string($result)) {
            return $result;
        }

        $json = json_encode(
            $result,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR,
        );

        return $json === false ? '(unserializable result)' : $json;
    }

    /**
     * @return array<string, mixed>
     */
    protected function toolResult(string $text, bool $isError = false): array
    {
        return [
            'content' => [
                [
                    'type' => 'text',
                    'text' => $text,
                ],
            ],
            'isError' => $isError,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function errorResponse(mixed $id, int $code, string $message): array
    {
        return [
            'jsonrpc' => self::JSONRPC_VERSION,
            'id'      => $id,
            'error'   => [
                'code'    => $code,
                'message' => $message,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $response
     */
    protected function send(array $response): void
    {
        // Unwrap the batch marker used by handleLine().
        $payload = array_key_exists('__batch', $response) ? $response['__batch'] : $response;

        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        if ($json === false) {
            $json = json_encode($this->errorResponse(
                $response['id'] ?? null,
                self::ERROR_INTERNAL,
                'Failed to encode response.',
            ));
        }

        fwrite($this->output, $json."\n");
        fflush($this->output);
    }

    /**
     * Diagnostics always go to stderr, never stdout, which belongs to the
     * protocol. When no stream is attached — handleLine() can be driven
     * directly, e.g. by boost:doctor and the test suite — the message is simply
     * dropped rather than raising a secondary error while handling an error.
     */
    protected function logError(Throwable $e): void
    {
        if (! is_resource($this->errorOutput)) {
            return;
        }

        fwrite(
            $this->errorOutput,
            sprintf("[codeigniter-boost] %s: %s in %s:%d\n", $e::class, $e->getMessage(), $e->getFile(), $e->getLine()),
        );
    }

    public function stop(): void
    {
        $this->shouldStop = true;
    }
}
