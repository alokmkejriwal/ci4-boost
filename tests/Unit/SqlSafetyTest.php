<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Tests\Unit;

use CodeIgniterBoost\Boost\Support\SqlSafety;
use CodeIgniterBoost\Boost\Tests\Support\TestCase;

/**
 * The read-only guard is the package's main security boundary: it is what stops
 * an agent from mutating a developer's database through database_query. It is
 * therefore tested adversarially, not just happy-path.
 */
final class SqlSafetyTest extends TestCase
{
    /**
     * @return list<string>
     */
    private function allowedQueries(): array
    {
        return [
            'SELECT * FROM users',
            'select id, email from users where active = 1',
            "SELECT * FROM users WHERE name = 'Robert; DROP TABLE users'",
            'SHOW TABLES',
            'SHOW CREATE TABLE orders',
            'DESCRIBE orders',
            'DESC orders',
            'EXPLAIN SELECT * FROM orders WHERE customer_id = 5',
            'EXPLAIN ANALYZE SELECT * FROM orders',
            'WITH recent AS (SELECT * FROM orders) SELECT * FROM recent',
            '  SELECT 1  ',
            "SELECT * FROM logs WHERE message LIKE '%DELETE FROM%'",
            '/* a leading comment */ SELECT 1',
            "SELECT * FROM t WHERE note = 'UPDATE me later'",
            'SELECT COUNT(*) FROM users',
            '(SELECT 1)',
        ];
    }

    /**
     * @return list<string>
     */
    private function blockedQueries(): array
    {
        return [
            // Plain mutations.
            'INSERT INTO users (email) VALUES (1)',
            'UPDATE users SET admin = 1',
            'DELETE FROM users',
            'DROP TABLE users',
            'DROP DATABASE app',
            'TRUNCATE users',
            'ALTER TABLE users ADD COLUMN admin INT',
            'CREATE TABLE evil (id INT)',
            'CREATE INDEX idx ON users (email)',
            'RENAME TABLE users TO users_old',
            'REPLACE INTO users (id) VALUES (1)',
            'GRANT ALL ON *.* TO app',
            'REVOKE ALL ON *.* FROM app',
            // Stored procedures can write regardless of the calling statement.
            'CALL do_something()',
            // Stacked statements.
            'SELECT 1; DROP TABLE users',
            'SELECT 1;DELETE FROM users',
            'SELECT 1 ; UPDATE users SET a = 1',
            // Comment-obscured mutation.
            'SELECT 1 -- harmless
             ; DROP TABLE users',
            // CTE that mutates.
            'WITH c AS (SELECT 1) INSERT INTO users SELECT * FROM c',
            'WITH c AS (SELECT 1) DELETE FROM users',
            'WITH c AS (SELECT 1) UPDATE users SET a = 1',
            // CTE that never reaches a SELECT.
            'WITH c AS (SELECT 1) SHOW TABLES',
            // File exfiltration / write primitives.
            "SELECT * FROM users INTO OUTFILE '/tmp/x'",
            "SELECT * INTO DUMPFILE '/tmp/x' FROM users",
            "SELECT LOAD_FILE('/etc/passwd')",
            // Not a statement at all.
            '',
            '   ',
            'nonsense',
            'USE other_database',
            'SET GLOBAL max_connections = 1',
            'LOCK TABLES users WRITE',
        ];
    }

    public function testAllowsReadOnlyStatements(): void
    {
        foreach ($this->allowedQueries() as $query) {
            $this->assertTrue(
                SqlSafety::isReadOnly($query),
                'Should have been allowed: '.$query,
            );
        }
    }

    public function testBlocksEverythingThatCouldMutateOrExfiltrate(): void
    {
        foreach ($this->blockedQueries() as $query) {
            $this->assertFalse(
                SqlSafety::isReadOnly($query),
                'Should have been blocked: '.$query,
            );
        }
    }

    public function testMutatingKeywordInsideAStringLiteralDoesNotBlockTheQuery(): void
    {
        // String contents are data, not statements; blocking these would make
        // the tool useless for querying log or content tables.
        $this->assertTrue(SqlSafety::isReadOnly("SELECT * FROM t WHERE a = 'DROP TABLE x'"));
        $this->assertTrue(SqlSafety::isReadOnly('SELECT * FROM t WHERE a = "INSERT INTO y"'));
        $this->assertTrue(SqlSafety::isReadOnly("SELECT 'it''s an UPDATE' AS note"));
    }

    public function testSemicolonInsideAStringLiteralIsNotTreatedAsStacking(): void
    {
        $this->assertTrue(SqlSafety::isReadOnly("SELECT * FROM t WHERE a = 'x; y'"));
    }

    public function testTrailingSemicolonIsFine(): void
    {
        $this->assertTrue(SqlSafety::isReadOnly('SELECT 1;'));
        $this->assertTrue(SqlSafety::isReadOnly('SELECT 1;   '));
    }

    public function testExtraKeywordsCanBeAllowListedViaConfig(): void
    {
        $this->assertFalse(SqlSafety::isReadOnly('CHECKSUM TABLE users'));
        $this->assertTrue(SqlSafety::isReadOnly('CHECKSUM TABLE users', ['CHECKSUM']));
        $this->assertTrue(SqlSafety::isReadOnly('checksum table users', ['checksum']));
    }

    public function testHardBlockedKeywordsCannotBeUnlockedByConfig(): void
    {
        // Allow-listing CALL would defeat the entire guard, because a stored
        // procedure can do anything. The same goes for the DDL/DML set.
        foreach ([
            ['CALL evil()', 'CALL'],
            ['INSERT INTO users VALUES (1)', 'INSERT'],
            ['DROP TABLE users', 'DROP'],
            ['UPDATE users SET a = 1', 'UPDATE'],
        ] as [$query, $keyword]) {
            $this->assertFalse(
                SqlSafety::isReadOnly($query, [$keyword]),
                $keyword.' must stay blocked even when allow-listed',
            );
        }
    }

    public function testBlockCommentCannotHideAStackedMutation(): void
    {
        $this->assertFalse(SqlSafety::isReadOnly('SELECT 1 /* comment */ ; DROP TABLE users'));
    }
}
