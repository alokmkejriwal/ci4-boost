<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Tests\Unit;

use BoostFakeConfigRegistry;
use BoostFakeConnection;
use CodeIgniterBoost\Boost\Config\Boost as BoostConfigClass;
use CodeIgniterBoost\Boost\Mcp\Server;
use CodeIgniterBoost\Boost\Mcp\ToolRegistry;
use CodeIgniterBoost\Boost\Mcp\Tools\ConfigDump;
use CodeIgniterBoost\Boost\Mcp\Tools\DatabaseConnections;
use CodeIgniterBoost\Boost\Mcp\Tools\DatabaseQuery;
use CodeIgniterBoost\Boost\Mcp\Tools\DatabaseSchema;
use CodeIgniterBoost\Boost\Mcp\Tools\FilterList;
use CodeIgniterBoost\Boost\Mcp\Tools\GetAbsoluteUrl;
use CodeIgniterBoost\Boost\Mcp\Tools\ValidationRuleList;
use CodeIgniterBoost\Boost\Support\BoostConfig;
use CodeIgniterBoost\Boost\Support\Redactor;
use CodeIgniterBoost\Boost\Tests\Support\TestCase;

/**
 * Runs the framework-dependent tools against a simulated CodeIgniter
 * environment (tests/Support/FakeCodeIgniter.php).
 *
 * What this proves: argument handling, filtering, error paths, secret
 * redaction, and that every payload survives JSON encoding — i.e. the logic
 * this package actually owns.
 *
 * What it does not prove: that the real framework's methods behave as assumed.
 * That is what `php spark boost:doctor` is for, on a real application.
 */
final class ToolBehaviourTest extends TestCase
{
    private bool $active = false;

    protected function setUp(): void
    {
        $this->active = defined('BOOST_FAKE_CI4');

        if (! $this->active) {
            return;
        }

        BoostFakeConfigRegistry::reset();
        BoostFakeConfigRegistry::$db = new BoostFakeConnection();
        BoostConfig::set(new BoostConfigClass());
    }

    protected function tearDown(): void
    {
        if ($this->active) {
            BoostFakeConfigRegistry::reset();
            BoostConfig::reset();
        }

        parent::tearDown();
    }

    /**
     * The suite runs under real PHPUnit too, where a real framework may be
     * present and these fakes are deliberately not installed.
     */
    private function skipUnlessFake(): bool
    {
        if (! $this->active) {
            $this->assertTrue(true, 'Skipped: real CodeIgniter environment');

            return true;
        }

        return false;
    }

    /**
     * Register a config object under a short name, using the real Config\*
     * class when one exists so tools' class checks are genuinely exercised.
     *
     * @param array<string, mixed> $properties
     */
    private function setConfig(string $name, array $properties): void
    {
        $class  = 'Config\\'.$name;
        $object = class_exists($class) ? new $class() : new \stdClass();

        foreach ($properties as $key => $value) {
            $object->{$key} = $value;
        }

        BoostFakeConfigRegistry::$configs[$name] = $object;
    }

    public function testDatabaseSchemaSummaryListsTablesAndColumnTypes(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        $result = (new DatabaseSchema())->handle(['summary' => true]);

        $this->assertSame('fake_app_db', $result['database']);
        $this->assertSame(3, $result['table_count']);
        $this->assertArrayHasKey('users', $result['tables']);
        $this->assertSame('int', $result['tables']['users']['id']);
        $this->assertSame('varchar', $result['tables']['users']['email']);
        // Summary mode must stay cheap: no index/FK detail.
        $this->assertArrayNotHasKey('indexes', $result['tables']['users']);
    }

    public function testDatabaseSchemaDetailIncludesIndexesAndForeignKeys(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        $result = (new DatabaseSchema())->handle(['summary' => false, 'filter' => 'order_items']);

        $this->assertCount(1, $result['tables']);
        $table = $result['tables']['order_items'];

        $this->assertArrayHasKey('columns', $table);
        $this->assertArrayHasKey('indexes', $table);
        $this->assertArrayHasKey('foreign_keys', $table);
        $this->assertCount(1, $table['foreign_keys']);
        $this->assertSame('orders', $table['foreign_keys'][0]['foreign_table_name']);
    }

    public function testDatabaseSchemaFilterIsCaseInsensitiveSubstringMatch(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        $result = (new DatabaseSchema())->handle(['summary' => true, 'filter' => 'ORDER']);

        $this->assertCount(2, $result['tables']);
        $this->assertArrayHasKey('orders', $result['tables']);
        $this->assertArrayHasKey('order_items', $result['tables']);
    }

    public function testDatabaseSchemaReportsConnectionFailureAsAnError(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        BoostFakeConfigRegistry::$db = null;

        $result = (new DatabaseSchema())->handle([]);

        $this->assertArrayHasKey('error', $result);
        $this->assertStringContainsString('Could not connect', $result['error']);
    }

    public function testDatabaseSchemaDegradesGracefullyWhenMetadataIsDenied(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        BoostFakeConfigRegistry::$db->failOnListTables = true;

        $result = (new DatabaseSchema())->handle([]);

        $this->assertArrayHasKey('error', $result);
        $this->assertStringContainsString('Access denied', $result['error']);
    }

    public function testDatabaseQueryReturnsRowsForAReadOnlyStatement(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        BoostFakeConfigRegistry::$db->rows = [
            ['id' => 1, 'email' => 'a@example.test'],
            ['id' => 2, 'email' => 'b@example.test'],
        ];

        $result = (new DatabaseQuery())->handle(['query' => 'SELECT id, email FROM users']);

        $this->assertSame(2, $result['row_count']);
        $this->assertFalse($result['truncated']);
        $this->assertSame('a@example.test', $result['rows'][0]['email']);
    }

    public function testDatabaseQueryRefusesMutationsBeforeTouchingTheDatabase(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        $result = (new DatabaseQuery())->handle(['query' => 'DELETE FROM users']);

        $this->assertArrayHasKey('error', $result);
        $this->assertStringContainsString('read-only', $result['error']);
        // Critically: nothing was sent to the database at all.
        $this->assertSame([], BoostFakeConfigRegistry::$db->executedQueries);
    }

    public function testDatabaseQueryTruncatesLargeResultSets(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        BoostFakeConfigRegistry::$db->rows = array_map(
            static fn (int $i): array => ['id' => $i],
            range(1, 500),
        );

        $config          = new BoostConfigClass();
        $config->maxRows = 10;
        BoostConfig::set($config);

        $result = (new DatabaseQuery())->handle(['query' => 'SELECT * FROM users']);

        $this->assertTrue($result['truncated']);
        $this->assertCount(10, $result['rows']);
        $this->assertSame(10, $result['row_count']);
    }

    public function testDatabaseQueryAppliesTheTablePrefixToRawSql(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        BoostFakeConfigRegistry::$db->DBPrefix = 'ci_';

        (new DatabaseQuery())->handle(['query' => 'SELECT * FROM users']);

        $this->assertStringContainsString('ci_users', BoostFakeConfigRegistry::$db->executedQueries[0]);
    }

    public function testDatabaseQueryDoesNotDoublePrefix(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        BoostFakeConfigRegistry::$db->DBPrefix = 'ci_';

        (new DatabaseQuery())->handle(['query' => 'SELECT * FROM ci_users']);

        $this->assertStringNotContainsString('ci_ci_users', BoostFakeConfigRegistry::$db->executedQueries[0]);
    }

    public function testDatabaseQueryReportsDatabaseErrorsWithoutThrowing(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        BoostFakeConfigRegistry::$db->failOnQuery = true;

        $result = (new DatabaseQuery())->handle(['query' => 'SELECT * FROM nope']);

        $this->assertArrayHasKey('error', $result);
        $this->assertStringContainsString('Table does not exist', $result['error']);
    }

    public function testDatabaseQueryRequiresAQueryArgument(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        $this->assertArrayHasKey('error', (new DatabaseQuery())->handle([]));
    }

    public function testDatabaseConnectionsRedactsCredentials(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        $this->setConfig('Database', [
            'defaultGroup' => 'default',
            'default'      => [
                'hostname' => 'localhost',
                'username' => 'app',
                'password' => 'super-secret',
                'database' => 'app_db',
                'DBDriver' => 'MySQLi',
                'DBPrefix' => '',
                'port'     => 3306,
            ],
        ]);

        $result = (new DatabaseConnections())->handle([]);
        $group  = $result['groups']['default'];

        $this->assertSame('default', $result['default']);
        $this->assertSame('localhost', $group['hostname']);
        $this->assertSame('app', $group['username']);
        $this->assertSame(3306, $group['port']);
        $this->assertSame('(redacted)', $group['password']);
        $this->assertStringNotContainsString('super-secret', (string) json_encode($result));
    }

    public function testConfigDumpRedactsSecretsButKeepsUsefulValues(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        $this->setConfig('Email', [
            'fromEmail' => 'noreply@example.test',
            'SMTPHost'  => 'smtp.example.test',
            'SMTPUser'  => 'mailer',
            'SMTPPass'  => 'mail-secret',
            'SMTPPort'  => 587,
        ]);

        $result = (new ConfigDump())->handle(['name' => 'Email']);
        $values = $result['values'];

        $this->assertSame('smtp.example.test', $values['SMTPHost']);
        $this->assertSame(587, $values['SMTPPort']);
        $this->assertSame(Redactor::PLACEHOLDER, $values['SMTPPass']);
        $this->assertStringNotContainsString('mail-secret', (string) json_encode($result));
    }

    public function testConfigDumpRejectsNamespaceTraversalAttempts(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        foreach (['../../etc/passwd', 'Foo\\Bar', 'App\\Models\\UserModel', ''] as $name) {
            $result = (new ConfigDump())->handle(['name' => $name]);

            $this->assertArrayHasKey('error', $result, 'Should refuse: '.$name);
        }
    }

    public function testConfigDumpReportsUnknownConfigClearly(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        $result = (new ConfigDump())->handle(['name' => 'NoSuchConfig']);

        $this->assertArrayHasKey('error', $result);
        $this->assertStringContainsString('does not exist', $result['error']);
    }

    public function testFilterListReportsAliasesGlobalsAndBindings(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        $this->setConfig('Filters', [
            'aliases' => [
                'csrf'    => 'CodeIgniter\Filters\CSRF',
                'session' => ['A', 'B'],
            ],
            'globals' => ['before' => ['csrf'], 'after' => []],
            'methods' => [],
            'filters' => ['session' => ['before' => ['admin/*']]],
        ]);

        $result = (new FilterList())->handle([]);

        $this->assertSame('CodeIgniter\Filters\CSRF', $result['aliases']['csrf']);
        $this->assertSame(['A', 'B'], $result['aliases']['session']);
        $this->assertSame(['csrf'], $result['globals']['before']);
        $this->assertArrayHasKey('session', $result['filters']);
    }

    public function testFilterListReportsAMissingConfigAsAnError(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        $result = (new FilterList())->handle([]);

        $this->assertArrayHasKey('error', $result);
    }

    public function testValidationRuleListSeparatesRuleGroupsFromRuleSets(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        $this->setConfig('Validation', [
            'ruleSets'  => [\CodeIgniterBoost\Boost\Support\SqlSafety::class],
            'templates' => ['list' => 'CodeIgniter\Validation\Views\list'],
            'signup'    => ['email' => 'required|valid_email', 'password' => 'required|min_length[8]'],
            'login'     => ['email' => 'required'],
        ]);

        $result = (new ValidationRuleList())->handle([]);

        $this->assertArrayHasKey('signup', $result['rule_groups']);
        $this->assertArrayHasKey('login', $result['rule_groups']);
        $this->assertSame('required|valid_email', $result['rule_groups']['signup']['email']);
        // templates and ruleSets are not rule groups.
        $this->assertArrayNotHasKey('templates', $result['rule_groups']);
        $this->assertArrayNotHasKey('ruleSets', $result['rule_groups']);
        $this->assertArrayHasKey(\CodeIgniterBoost\Boost\Support\SqlSafety::class, $result['rule_sets']);
    }

    public function testGetAbsoluteUrlBuildsUrlsAndResolvesNamedRoutes(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        $tool = new GetAbsoluteUrl();

        $this->assertSame('https://example.test/api/v1/users', $tool->handle(['path' => 'api/v1/users'])['url']);
        $this->assertSame('https://example.test/', $tool->handle([])['url']);
        $this->assertSame('https://example.test/users/1', $tool->handle(['route_name' => 'user.show'])['url']);

        $missing = $tool->handle(['route_name' => 'no.such.route']);
        $this->assertArrayHasKey('error', $missing);
        $this->assertStringContainsString('route_list', $missing['error']);
    }

    public function testEveryToolResultSurvivesTheFullToolsCallPath(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        // Drive each no-argument tool through the real server, exactly as an
        // editor would, and require a well-formed, JSON-encodable response even
        // when the underlying subsystem is unavailable.
        $this->setConfig('Database', ['defaultGroup' => 'default', 'default' => ['DBDriver' => 'MySQLi', 'password' => 'x']]);

        $registry = ToolRegistry::fromConfig(new BoostConfigClass());
        $server   = new Server($registry, 'codeigniter-boost', 'test');

        foreach ($registry->all() as $tool) {
            if (($tool->inputSchema()['required'] ?? []) !== []) {
                continue;
            }

            $response = $server->handleLine((string) json_encode([
                'jsonrpc' => '2.0',
                'id'      => 1,
                'method'  => 'tools/call',
                'params'  => ['name' => $tool->name()],
            ]));

            $this->assertIsArray($response, $tool->name().' produced no response');
            $this->assertArrayHasKey('result', $response, $tool->name().' returned a transport error');
            $this->assertIsString(
                $response['result']['content'][0]['text'] ?? null,
                $tool->name().' must return text content',
            );
            $this->assertIsString(
                json_encode($response),
                $tool->name().' response must be JSON-encodable',
            );
        }
    }

    public function testNoToolLeaksASecretThroughTheServer(): void
    {
        if ($this->skipUnlessFake()) {
            return;
        }

        $secret = 'p4ssw0rd-do-not-leak';

        $this->setConfig('Database', [
            'defaultGroup' => 'default',
            'default'      => ['DBDriver' => 'MySQLi', 'hostname' => 'localhost', 'password' => $secret],
        ]);
        $this->setConfig('Email', ['SMTPPass' => $secret, 'SMTPHost' => 'smtp.example.test']);

        $registry = ToolRegistry::fromConfig(new BoostConfigClass());
        $server   = new Server($registry, 'codeigniter-boost', 'test');

        foreach ($registry->all() as $tool) {
            $arguments = $tool->name() === 'config_dump' ? ['name' => 'Email'] : [];

            if ($arguments === [] && ($tool->inputSchema()['required'] ?? []) !== []) {
                continue;
            }

            $response = $server->handleLine((string) json_encode([
                'jsonrpc' => '2.0',
                'id'      => 1,
                'method'  => 'tools/call',
                'params'  => ['name' => $tool->name(), 'arguments' => $arguments],
            ]));

            $this->assertStringNotContainsString(
                $secret,
                (string) json_encode($response),
                $tool->name().' leaked a credential',
            );
        }
    }
}
