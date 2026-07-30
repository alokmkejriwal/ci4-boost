<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp;

use InvalidArgumentException;

/**
 * Thrown when a JSON-RPC request carries malformed or missing params, so the
 * server can answer with the reserved -32602 code instead of a generic error.
 */
class InvalidParamsException extends InvalidArgumentException
{
}
