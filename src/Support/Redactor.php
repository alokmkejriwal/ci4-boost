<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Support;

/**
 * Strips secrets out of config arrays before they're handed to an AI agent.
 *
 * Config objects routinely hold API keys, encryption keys, SMTP passwords and
 * database credentials. Those must never leave the machine, so anything whose
 * key name looks sensitive is replaced with a placeholder. Matching is on the
 * key name, recursively, and deliberately broad — a false positive costs the
 * agent one harmless field, a false negative leaks a credential.
 */
class Redactor
{
    /**
     * Substrings which, if present in a key name, mean the value is secret.
     *
     * @var list<string>
     */
    public const SENSITIVE_KEY_FRAGMENTS = [
        // 'pass' rather than only 'password': CodeIgniter's own Email config
        // uses SMTPPass, and plenty of third-party configs use variants like
        // "pass", "dbPass" or "userPass".
        'pass',
        'secret',
        'token',
        'apikey',
        'api_key',
        'privatekey',
        'private_key',
        'encryption',
        'salt',
        'hash',
        'credential',
        'dsn',
        'auth',
        'cert',
        'signature',
    ];

    public const PLACEHOLDER = '(redacted)';

    /**
     * Keys that contain a sensitive fragment but are safe (and useful) to show.
     *
     * @var list<string>
     */
    protected const ALLOWED_KEYS = [
        'authenticator',
        'authenticators',
        'hashalgorithm',
        'passwordvalidators',
        'authenticatorheader',
    ];

    public static function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower($key);

        if (in_array($normalized, self::ALLOWED_KEYS, true)) {
            return false;
        }

        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (str_contains($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    public static function redactArray(array $data, int $depth = 0): array
    {
        // Guard against pathological nesting / recursive structures.
        if ($depth > 12) {
            return ['(truncated)'];
        }

        $out = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitiveKey($key)) {
                // Preserve whether it was set at all — that's often what the
                // agent actually needs to know — without revealing the value.
                $out[$key] = ($value === null || $value === '' || $value === [])
                    ? $value
                    : self::PLACEHOLDER;

                continue;
            }

            if (is_array($value)) {
                $out[$key] = self::redactArray($value, $depth + 1);

                continue;
            }

            if (is_object($value)) {
                $out[$key] = self::redactArray(get_object_vars($value), $depth + 1);

                continue;
            }

            $out[$key] = $value;
        }

        return $out;
    }
}
