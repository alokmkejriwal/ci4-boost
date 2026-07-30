<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Tests\Unit;

use CodeIgniterBoost\Boost\Support\Redactor;
use CodeIgniterBoost\Boost\Tests\Support\TestCase;

/**
 * config_dump and shield_info hand config objects to a remote model, so the
 * redactor is a privacy boundary: a miss here leaks a real credential.
 */
final class RedactorTest extends TestCase
{
    public function testRedactsObviousSecretKeys(): void
    {
        $result = Redactor::redactArray([
            'password'      => 'hunter2',
            'db_password'   => 'hunter2',
            'apiKey'        => 'sk-live-123',
            'api_key'       => 'sk-live-123',
            'secret'        => 'shh',
            'clientSecret'  => 'shh',
            'token'         => 'abc',
            'accessToken'   => 'abc',
            'encryptionKey' => 'k',
            'salt'          => 's',
            'DSN'           => 'mysql://user:pw@host/db',
            'privateKey'    => '-----BEGIN',
            'certPath'      => '/etc/ssl/x.pem',
            'signature'     => 'sig',
        ]);

        foreach ($result as $key => $value) {
            $this->assertSame(Redactor::PLACEHOLDER, $value, $key.' must be redacted');
        }
    }

    public function testLeavesHarmlessValuesAlone(): void
    {
        $result = Redactor::redactArray([
            'baseURL'       => 'https://example.test/',
            'indexPage'     => 'index.php',
            'port'          => 3306,
            'DBDriver'      => 'MySQLi',
            'debug'         => true,
            'charset'       => 'utf8mb4',
            'sessionDriver' => 'FileHandler',
        ]);

        $this->assertSame('https://example.test/', $result['baseURL']);
        $this->assertSame(3306, $result['port']);
        $this->assertSame('MySQLi', $result['DBDriver']);
        $this->assertTrue($result['debug']);
        $this->assertSame('utf8mb4', $result['charset']);
    }

    public function testRedactsNestedStructures(): void
    {
        $result = Redactor::redactArray([
            'default' => [
                'hostname' => 'localhost',
                'password' => 'hunter2',
                'options'  => ['apiToken' => 'nested-secret'],
            ],
        ]);

        $this->assertSame('localhost', $result['default']['hostname']);
        $this->assertSame(Redactor::PLACEHOLDER, $result['default']['password']);
        $this->assertSame(Redactor::PLACEHOLDER, $result['default']['options']['apiToken']);
    }

    public function testRedactsInsideObjects(): void
    {
        $nested           = new \stdClass();
        $nested->password = 'hunter2';
        $nested->hostname = 'db.internal';

        $result = Redactor::redactArray(['group' => $nested]);

        $this->assertSame(Redactor::PLACEHOLDER, $result['group']['password']);
        $this->assertSame('db.internal', $result['group']['hostname']);
    }

    public function testPreservesEmptinessSoAgentsCanTellUnsetFromSet(): void
    {
        // Whether a credential is configured at all is useful, non-sensitive
        // information — so empty stays empty rather than becoming "(redacted)".
        $result = Redactor::redactArray([
            'password' => '',
            'token'    => null,
            'keys'     => [],
        ]);

        $this->assertSame('', $result['password']);
        $this->assertNull($result['token']);
        $this->assertSame([], $result['keys']);
    }

    public function testKeepsUsefulShieldKeysThatMerelyLookSensitive(): void
    {
        // Shield's config is full of keys containing "auth" that describe
        // structure rather than secrets; redacting them would gut shield_info.
        $result = Redactor::redactArray([
            'authenticators' => ['session' => 'Session'],
            'authenticator'  => 'session',
            'hashAlgorithm'  => PASSWORD_DEFAULT,
        ]);

        $this->assertSame(['session' => 'Session'], $result['authenticators']);
        $this->assertSame('session', $result['authenticator']);
        $this->assertNotSame(Redactor::PLACEHOLDER, $result['hashAlgorithm']);
    }

    public function testIsCaseInsensitive(): void
    {
        $result = Redactor::redactArray([
            'PASSWORD' => 'x',
            'Api_Key'  => 'x',
            'SeCrEt'   => 'x',
        ]);

        foreach ($result as $value) {
            $this->assertSame(Redactor::PLACEHOLDER, $value);
        }
    }

    public function testSurvivesDeeplyNestedInput(): void
    {
        // Guards against a stack overflow on pathological or cyclic-ish config.
        $deep = 'leaf';

        for ($i = 0; $i < 40; $i++) {
            $deep = ['level' => $deep];
        }

        $result = Redactor::redactArray(['root' => $deep]);

        $this->assertIsArray($result);
    }

    public function testIsSensitiveKeyIsUsableDirectly(): void
    {
        $this->assertTrue(Redactor::isSensitiveKey('password'));
        $this->assertTrue(Redactor::isSensitiveKey('SMTPPass'));
        $this->assertFalse(Redactor::isSensitiveKey('hostname'));
        $this->assertFalse(Redactor::isSensitiveKey('authenticator'));
    }
}
