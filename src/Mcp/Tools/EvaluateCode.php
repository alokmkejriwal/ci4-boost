<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use CodeIgniterBoost\Boost\Mcp\BaseTool;
use CodeIgniterBoost\Boost\Support\BoostConfig;
use Throwable;

/**
 * Arbitrary PHP execution inside the booted app, Tinker-style.
 *
 * This is the most dangerous tool in the package and is opt-in for that reason:
 * it is equivalent to handing the agent a shell. ToolRegistry does not even
 * register it unless enableEvaluateCode is true, so on a default install it is
 * neither advertised nor callable.
 */
class EvaluateCode extends BaseTool
{
    public function name(): string
    {
        return 'evaluate_code';
    }

    public function description(): string
    {
        return 'Execute PHP statements inside the booted application (helpers, service(), config(), '
            .'db_connect(), models and App\\ classes are all available) and return the value of the last '
            .'expression plus anything echoed. Use it to verify an assumption about real behaviour. '
            .'DANGEROUS: equivalent to shell access; only ever enabled in local development.';
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function inputSchema(): array
    {
        return $this->objectSchema([
            'code' => [
                'type'        => 'string',
                'description' => 'PHP statements without the opening <?php tag. '
                    .'Use "return ...;" to control what comes back.',
            ],
        ], ['code']);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        $config = BoostConfig::get();

        if (! $config->enableEvaluateCode) {
            return [
                'error' => 'evaluate_code is disabled. Set $enableEvaluateCode = true in app/Config/Boost.php '
                    .'to enable it (local development only — this is equivalent to full shell access).',
            ];
        }

        $code = (string) ($arguments['code'] ?? '');

        if (trim($code) === '') {
            return ['error' => 'A "code" argument is required.'];
        }

        // Anything the evaluated code echoes must be captured, not written to
        // stdout, or it would corrupt the JSON-RPC stream.
        ob_start();

        try {
            $result = eval($this->normalize($code));
        } catch (Throwable $e) {
            $output = (string) ob_get_clean();

            return [
                'error'  => $e::class.': '.$e->getMessage(),
                'line'   => $e->getLine(),
                'output' => $output,
            ];
        }

        $output = (string) ob_get_clean();

        return [
            'result'      => $this->stringify($result),
            'result_type' => get_debug_type($result),
            'output'      => $output,
        ];
    }

    /**
     * eval() needs a trailing semicolon, but adding one to code that already
     * ends in `;` or a closing brace is a syntax error.
     */
    protected function normalize(string $code): string
    {
        $trimmed = rtrim(trim($code));

        if ($trimmed === '') {
            return ';';
        }

        $last = substr($trimmed, -1);

        return in_array($last, [';', '}'], true) ? $trimmed : $trimmed.';';
    }

    protected function stringify(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if ($value === null) {
            return '(null)';
        }

        if (is_scalar($value)) {
            return var_export($value, true);
        }

        $json = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return $json === false ? var_export($value, true) : $json;
    }
}
