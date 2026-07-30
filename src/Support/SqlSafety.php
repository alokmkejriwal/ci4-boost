<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Support;

/**
 * Guards the database_query MCP tool so agents can only ever run
 * read-only statements against a live MariaDB / MySQL connection.
 *
 * This is deliberately conservative: an allow-list of leading keywords,
 * not a deny-list of dangerous ones, because deny-lists are trivially
 * bypassed (e.g. comments, stacked queries, vendor-specific syntax).
 */
class SqlSafety
{
    /**
     * @var list<string>
     */
    protected const BASE_ALLOW_LIST = [
        'SELECT',
        'SHOW',
        'EXPLAIN',
        'DESCRIBE',
        'DESC',
        'WITH',
    ];

    /**
     * Statements that are inherently incapable of changing anything, whatever
     * words appear later in them.
     *
     * `SHOW CREATE TABLE x` and `DESCRIBE x` are pure introspection and are
     * genuinely useful to an agent, but they trip the mutation-keyword scan
     * below, so they're exempted from it. The scan still applies to SELECT,
     * WITH and EXPLAIN — notably EXPLAIN, because `EXPLAIN ANALYZE DELETE ...`
     * really does execute the delete on MariaDB.
     *
     * @var list<string>
     */
    protected const INTROSPECTION_ONLY = [
        'SHOW',
        'DESCRIBE',
        'DESC',
    ];

    /**
     * @param list<string> $extraAllowed additional leading keywords to allow (config-driven)
     */
    public static function isReadOnly(string $query, array $extraAllowed = []): bool
    {
        $query = ltrim($query);

        if ($query === '') {
            return false;
        }

        // Reject stacked statements outright: a semicolon followed by more
        // non-whitespace content means more than one statement was sent.
        $stripped = self::stripStringLiteralsAndComments($query);

        if (preg_match('/;\s*\S/', $stripped)) {
            return false;
        }

        $firstWord = strtoupper((string) strtok($stripped, " \t\n\r("));

        $allowList = array_merge(self::BASE_ALLOW_LIST, array_map('strtoupper', $extraAllowed));

        if (! in_array($firstWord, $allowList, true)) {
            return false;
        }

        if ($firstWord === 'WITH') {
            // A CTE must eventually resolve to a SELECT, and must never
            // contain a mutating statement after its closing paren.
            if (! preg_match('/\)\s*SELECT\b/i', $stripped)) {
                return false;
            }

            if (preg_match('/\)\s*(DELETE|UPDATE|INSERT|DROP|ALTER|TRUNCATE|REPLACE|RENAME|CREATE|GRANT|REVOKE)\b/i', $stripped)) {
                return false;
            }
        }

        // Pure introspection statements can't mutate anything, so they skip the
        // keyword scan below (which would otherwise reject `SHOW CREATE TABLE`).
        if (in_array($firstWord, self::INTROSPECTION_ONLY, true)) {
            return true;
        }

        // Belt-and-braces: even inside an allowed statement, forbid any
        // data-mutating keyword from appearing (guards against things like
        // `SELECT ... INTO OUTFILE`, `EXPLAIN ANALYZE DELETE ...`, or sneaky
        // subquery mutations some dialects permit). CALL is deliberately
        // hard-blocked here and can never be unlocked via config's
        // additionalReadOnlyKeywords, because a stored procedure invoked
        // through CALL can perform arbitrary writes regardless of what the
        // calling statement looks like — allow-listing it would defeat the
        // point of this guard.
        if (preg_match('/\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|REPLACE|RENAME|CREATE|GRANT|REVOKE|CALL|LOAD_FILE|INTO\s+OUTFILE|INTO\s+DUMPFILE)\b/i', $stripped)) {
            return false;
        }

        return true;
    }

    /**
     * Remove quoted string literals and comments so keyword scanning
     * above doesn't get confused by a mutating keyword sitting inside a
     * string value or a comment.
     */
    protected static function stripStringLiteralsAndComments(string $query): string
    {
        // Strip -- line comments and /* */ block comments.
        $query = (string) preg_replace('/--.*$/m', ' ', $query);
        $query = (string) preg_replace('/\/\*.*?\*\//s', ' ', $query);

        // Strip single- and double-quoted and backtick-quoted literals.
        $query = (string) preg_replace('/\'(?:[^\'\\\\]|\\\\.)*\'/s', "''", $query);
        $query = (string) preg_replace('/"(?:[^"\\\\]|\\\\.)*"/s', '""', $query);
        $query = (string) preg_replace('/`(?:[^`]|``)*`/s', '``', $query);

        return $query;
    }
}
