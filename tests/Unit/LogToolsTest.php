<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Tests\Unit;

use CodeIgniterBoost\Boost\Config\Boost as BoostConfigClass;
use CodeIgniterBoost\Boost\Mcp\Tools\EvaluateCode;
use CodeIgniterBoost\Boost\Mcp\Tools\LastError;
use CodeIgniterBoost\Boost\Mcp\Tools\ReadLogEntries;
use CodeIgniterBoost\Boost\Support\BoostConfig;
use CodeIgniterBoost\Boost\Tests\Support\TestCase;

/**
 * Tools that only touch the filesystem or PHP itself, so they can be exercised
 * without booting a CodeIgniter application.
 */
final class LogToolsTest extends TestCase
{
    private function seedLogs(string $day, string $contents): void
    {
        $dir = rtrim(WRITEPATH, '/\\').'/logs';

        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        file_put_contents($dir.'/log-'.$day.'.log', $contents);
    }

    private function clearLogs(): void
    {
        foreach (glob(rtrim(WRITEPATH, '/\\').'/logs/log-*.log') ?: [] as $file) {
            @unlink($file);
        }
    }

    protected function tearDown(): void
    {
        $this->clearLogs();
        BoostConfig::reset();
        parent::tearDown();
    }

    public function testReadLogEntriesReturnsTheMostRecentLines(): void
    {
        $this->clearLogs();
        $this->seedLogs('2026-07-30', implode("\n", [
            'DEBUG - 2026-07-30 10:00:00 --> one',
            'DEBUG - 2026-07-30 10:00:01 --> two',
            'DEBUG - 2026-07-30 10:00:02 --> three',
        ]));

        $result = (new ReadLogEntries())->handle(['lines' => 2]);

        $this->assertSame('log-2026-07-30.log', $result['file']);
        $this->assertCount(2, $result['lines']);
        $this->assertStringContainsString('three', $result['lines'][1]);
    }

    public function testReadLogEntriesPrefersTheNewestFile(): void
    {
        $this->clearLogs();
        $this->seedLogs('2026-07-28', 'DEBUG - 2026-07-28 10:00:00 --> older');
        $this->seedLogs('2026-07-30', 'DEBUG - 2026-07-30 10:00:00 --> newer');

        $result = (new ReadLogEntries())->handle([]);

        $this->assertSame('log-2026-07-30.log', $result['file']);
    }

    public function testReadLogEntriesCanFilterByLevel(): void
    {
        $this->clearLogs();
        $this->seedLogs('2026-07-30', implode("\n", [
            'DEBUG - 2026-07-30 10:00:00 --> noise',
            'ERROR - 2026-07-30 10:00:01 --> the real problem',
            'DEBUG - 2026-07-30 10:00:02 --> more noise',
        ]));

        $result = (new ReadLogEntries())->handle(['level' => 'error']);

        $this->assertCount(1, $result['lines']);
        $this->assertStringContainsString('the real problem', $result['lines'][0]);
    }

    public function testReadLogEntriesIsCappedByConfig(): void
    {
        $this->clearLogs();
        $this->seedLogs('2026-07-30', implode("\n", array_map(
            static fn (int $i): string => "DEBUG - 2026-07-30 10:00:00 --> line {$i}",
            range(1, 50)
        )));

        $config              = new BoostConfigClass();
        $config->maxLogLines = 5;
        BoostConfig::set($config);

        // Asking for far more than the cap must still respect the cap, so a
        // huge log can't blow up the agent's context window.
        $result = (new ReadLogEntries())->handle(['lines' => 10000]);

        $this->assertCount(5, $result['lines']);
    }

    public function testReadLogEntriesReportsMissingLogsClearly(): void
    {
        $this->clearLogs();

        $result = (new ReadLogEntries())->handle([]);

        $this->assertArrayHasKey('error', $result);
        $this->assertStringContainsString('No log file found', $result['error']);
    }

    public function testLastErrorFindsTheMostRecentErrorWithItsTrace(): void
    {
        $this->clearLogs();
        $this->seedLogs('2026-07-30', implode("\n", [
            'DEBUG - 2026-07-30 10:00:00 --> starting up',
            'ERROR - 2026-07-30 10:00:01 --> An earlier failure',
            'DEBUG - 2026-07-30 10:00:02 --> carrying on',
            'ERROR - 2026-07-30 10:00:03 --> DivisionByZeroError: Division by zero',
            '  #0 APPPATH/Controllers/Home.php(12): Home->index()',
            '  #1 SYSTEMPATH/CodeIgniter.php(933): Home->index()',
            'DEBUG - 2026-07-30 10:00:04 --> after the error',
        ]));

        $result = (new LastError())->handle([]);

        $this->assertTrue($result['found']);
        $this->assertStringContainsString('Division by zero', $result['entry']);
        $this->assertStringNotContainsString('An earlier failure', $result['entry']);
        $this->assertCount(2, $result['trace']);
        $this->assertStringContainsString('Home.php(12)', $result['trace'][0]);
    }

    public function testLastErrorMatchesAllSeriousLevels(): void
    {
        foreach (['CRITICAL', 'ALERT', 'EMERGENCY'] as $level) {
            $this->clearLogs();
            $this->seedLogs('2026-07-30', $level.' - 2026-07-30 10:00:00 --> something bad');

            $result = (new LastError())->handle([]);

            $this->assertTrue($result['found'], $level.' should be treated as an error');
        }
    }

    public function testLastErrorIgnoresNonErrorLevels(): void
    {
        $this->clearLogs();
        $this->seedLogs('2026-07-30', implode("\n", [
            'DEBUG - 2026-07-30 10:00:00 --> nothing wrong',
            'INFO - 2026-07-30 10:00:01 --> all good',
            'WARNING - 2026-07-30 10:00:02 --> not an error',
        ]));

        $result = (new LastError())->handle([]);

        $this->assertFalse($result['found']);
        $this->assertArrayHasKey('message', $result);
    }

    public function testLastErrorSearchesBackThroughOlderFiles(): void
    {
        $this->clearLogs();
        $this->seedLogs('2026-07-28', 'ERROR - 2026-07-28 10:00:00 --> old but real');
        $this->seedLogs('2026-07-30', 'DEBUG - 2026-07-30 10:00:00 --> quiet day');

        $result = (new LastError())->handle([]);

        $this->assertTrue($result['found']);
        $this->assertSame('log-2026-07-28.log', $result['file']);
    }

    public function testEvaluateCodeIsRefusedWhenDisabled(): void
    {
        BoostConfig::set(new BoostConfigClass());

        $result = (new EvaluateCode())->handle(['code' => 'return 1 + 1;']);

        $this->assertArrayHasKey('error', $result);
        $this->assertStringContainsString('disabled', $result['error']);
        $this->assertArrayNotHasKey('result', $result);
    }

    public function testEvaluateCodeRunsWhenExplicitlyEnabled(): void
    {
        $config                     = new BoostConfigClass();
        $config->enableEvaluateCode = true;
        BoostConfig::set($config);

        $result = (new EvaluateCode())->handle(['code' => 'return 40 + 2;']);

        $this->assertSame('42', $result['result']);
        $this->assertSame('int', $result['result_type']);
    }

    public function testEvaluateCodeCapturesEchoedOutputInsteadOfLeakingItToStdout(): void
    {
        // Anything echoed must be captured: writing to stdout would corrupt the
        // JSON-RPC stream and kill the session.
        $config                     = new BoostConfigClass();
        $config->enableEvaluateCode = true;
        BoostConfig::set($config);

        ob_start();
        $result       = (new EvaluateCode())->handle(['code' => 'echo "hello from the app"; return true;']);
        $leaked       = (string) ob_get_clean();

        $this->assertSame('', $leaked, 'evaluate_code must not leak output to the caller');
        $this->assertStringContainsString('hello from the app', $result['output']);
    }

    public function testEvaluateCodeReportsErrorsWithoutCrashing(): void
    {
        $config                     = new BoostConfigClass();
        $config->enableEvaluateCode = true;
        BoostConfig::set($config);

        $result = (new EvaluateCode())->handle(['code' => 'throw new \RuntimeException("boom");']);

        $this->assertArrayHasKey('error', $result);
        $this->assertStringContainsString('boom', $result['error']);
    }

    public function testEvaluateCodeToleratesCodeWithOrWithoutTrailingSemicolon(): void
    {
        $config                     = new BoostConfigClass();
        $config->enableEvaluateCode = true;
        BoostConfig::set($config);

        $tool = new EvaluateCode();

        $this->assertSame('3', $tool->handle(['code' => 'return 1 + 2'])['result']);
        $this->assertSame('3', $tool->handle(['code' => 'return 1 + 2;'])['result']);
        $this->assertArrayHasKey('result', $tool->handle(['code' => 'if (true) { $x = 1; }']));
    }

    public function testEvaluateCodeRejectsEmptyInput(): void
    {
        $config                     = new BoostConfigClass();
        $config->enableEvaluateCode = true;
        BoostConfig::set($config);

        $this->assertArrayHasKey('error', (new EvaluateCode())->handle(['code' => '   ']));
    }
}
