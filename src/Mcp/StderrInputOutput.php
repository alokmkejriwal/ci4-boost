<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp;

use CodeIgniter\CLI\InputOutput;

/**
 * Forces every CLI write to STDERR while the MCP server owns STDOUT.
 *
 * CodeIgniter's CLI::write() goes through InputOutput::fwrite(), which writes
 * directly to the STDOUT stream handle and so bypasses PHP output buffering.
 * Any framework or application code that logs via CLI::write() during a tool
 * call would therefore inject plain text into the middle of our JSON-RPC
 * stream. Swapping the IO implementation redirects all of it to STDERR, where
 * editors surface it as server logs.
 */
class StderrInputOutput extends InputOutput
{
    /**
     * @param resource $handle
     */
    public function fwrite($handle, string $string): void
    {
        fwrite(STDERR, $string);
    }

    /**
     * The MCP server owns STDIN, so interactive prompts can never work here.
     * Returning an empty string makes CLI::prompt() fall through to its default
     * instead of consuming a JSON-RPC message off the wire.
     */
    public function input(?string $prefix = null): string
    {
        return '';
    }
}
