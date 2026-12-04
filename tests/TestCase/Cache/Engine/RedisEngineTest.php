<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://book.cakephp.org/view/1196/Testing CakePHP(tm) Tests
 * @since         2.2.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Cache\Engine;

use __PHP_Incomplete_Class;
use Cake\Cache\Cache;
use Cake\Cache\Engine\RedisEngine;
use Cake\TestSuite\TestCase;
use DateInterval;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Redis;
use stdClass;
use function Cake\Core\env;

/**
 * RedisEngineTest class
 */
class RedisEngineTest extends TestCase
{
    use EngineEventsTrait;

    /**
     * @var string
     */
    protected $port = '6379';

    private ?bool $skipTest = null;

    /**
     * setUp method
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->skipIf(!class_exists('Redis'), 'Redis extension is not installed or configured properly.');

        $this->port = env('REDIS_PORT', $this->port);

        if ($this->skipTest === null) {
            // phpcs:disable
            $socket = @fsockopen('127.0.0.1', (int)$this->port, $errno, $errstr, 1);
            // phpcs:enable

            $this->skipTest = $socket === false;

            if ($socket !== false) {
                fclose($socket);
            }
        }

        if ($this->skipTest) {
            if (env('REDIS_PORT')) {
                $this->fail('REDIS_PORT is set, but Redis is not reachable.');
            }
            $this->markTestSkipped('Redis is not running.');
        }

        Cache::enable();
        $this->_configCache();
        // The server outlives the test, so start without keys an earlier test wrote
        Cache::clear('redis');
    }

    /**
     * tearDown method
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        Cache::drop('redis');
        Cache::drop('redis2');
        Cache::drop('redis_clear_blocking');
        Cache::drop('redis_dsn');
        Cache::drop('redis_groups');
        Cache::drop('redis_helper');
    }

    /**
     * Helper method for testing.
     *
     * @param array $config
     */
    protected function _configCache($config = []): void
    {
        $defaults = [
            'className' => 'Redis',
            'prefix' => 'cake_',
            'duration' => 3600,
            'port' => $this->port,
        ];
        $this->engine = 'redis';
        Cache::drop('redis');
        Cache::setConfig('redis', array_merge($defaults, $config));
    }

    /**
     * testConfig method
     */
    public function testConfig(): void
    {
        $config = Cache::pool('redis')->getConfig();
        $expecting = [
            'prefix' => 'cake_',
            'duration' => 3600,
            'groups' => [],
            'server' => '127.0.0.1',
            'port' => $this->port,
            'tls' => false,
            'timeout' => 0,
            'persistent' => true,
            'password' => false,
            'database' => 0,
            'unix_socket' => false,
            'host' => null,
            'scanCount' => 10,
            'readTimeout' => 0,
            'clusterName' => null,
            'nodes' => [],
            'clearUsesFlushDb' => false,
            'failover' => null,
            'allowedClasses' => true,
            'username' => null,
        ];
        $this->assertEquals($expecting, $config);
    }

    /**
     * testConfigDsn method
     */
    public function testConfigDsn(): void
    {
        Cache::setConfig('redis_dsn', [
            'url' => 'redis://localhost:' . $this->port . '?database=1&prefix=redis_',
        ]);

        $config = Cache::pool('redis_dsn')->getConfig();
        $expecting = [
            'prefix' => 'redis_',
            'duration' => 3600,
            'groups' => [],
            'server' => 'localhost',
            'port' => $this->port,
            'tls' => false,
            'timeout' => 0,
            'persistent' => true,
            'password' => false,
            'database' => '1',
            'unix_socket' => false,
            'host' => 'localhost',
            'scheme' => 'redis',
            'scanCount' => 10,
            'readTimeout' => 0,
            'clusterName' => null,
            'nodes' => [],
            'clearUsesFlushDb' => false,
            'failover' => null,
            'allowedClasses' => true,
            'username' => null,
        ];
        $this->assertEquals($expecting, $config);
    }

    /**
     * Test that the username and password from the DSN userinfo are parsed into the config.
     */
    public function testConfigDsnWithUsername(): void
    {
        $config = Cache::parseDsn('redis://cake:secret@localhost:6379');

        $this->assertSame('cake', $config['username']);
        $this->assertSame('secret', $config['password']);
    }

    /**
     * Test that username and password are sent together to auth() for Redis ACL.
     */
    public function testConnectWithUsername(): void
    {
        $Redis = Mockery::mock(RedisEngine::class)
            ->makePartial();

        $phpredis = Mockery::mock(Redis::class);

        $phpredis->shouldReceive('connect')
            ->once()
            ->andReturn(true);

        $phpredis->shouldReceive('auth')
            ->once()
            ->with(['cake', 'secret'])
            ->andReturn(true);

        $phpredis->shouldReceive('select')
            ->once()
            ->andReturn(true);

        $Redis->shouldAllowMockingProtectedMethods();
        $Redis->shouldReceive('_createRedisInstance')
            ->once()
            ->andReturn($phpredis);

        $config = [
            'port' => $this->port,
            'persistent' => false,
            'username' => 'cake',
            'password' => 'secret',
        ];

        $this->assertTrue($Redis->init($config + Cache::pool('redis')->getConfig()));
    }

    /**
     * @return array<string, array{0: array|string, 1: string|null}>
     */
    public static function passwordOnlyProvider(): array
    {
        return [
            'password string' => ['secret', null],
            'credentials array' => [['cake', 'secret'], null],
            'default username' => ['secret', 'default'],
            'zero password' => ['0', null],
        ];
    }

    /**
     * Test that the password is sent to auth() as-is when no username, or the
     * `default` username, is configured. Keeps support for passing
     * `['user', 'secret']` as the password and for Redis < 6.
     */
    #[DataProvider('passwordOnlyProvider')]
    public function testConnectWithPasswordOnly(array|string $password, ?string $username): void
    {
        $Redis = Mockery::mock(RedisEngine::class)
            ->makePartial();

        $phpredis = Mockery::mock(Redis::class);

        $phpredis->shouldReceive('connect')
            ->once()
            ->andReturn(true);

        $phpredis->shouldReceive('auth')
            ->once()
            ->with($password)
            ->andReturn(true);

        $phpredis->shouldReceive('select')
            ->once()
            ->andReturn(true);

        $Redis->shouldAllowMockingProtectedMethods();
        $Redis->shouldReceive('_createRedisInstance')
            ->once()
            ->andReturn($phpredis);

        $config = [
            'port' => $this->port,
            'persistent' => false,
            'username' => $username,
            'password' => $password,
        ];

        $this->assertTrue($Redis->init($config + Cache::pool('redis')->getConfig()));
    }

    /**
     * @return array<string, array{0: string|null, 1: array|string|false, 2: array|string|false}>
     */
    public static function authCredentialsProvider(): array
    {
        return [
            'no password' => [null, false, false],
            'username without password' => ['cake', false, false],
            'password only' => [null, 'secret', 'secret'],
            'credentials array as password' => [null, ['cake', 'secret'], ['cake', 'secret']],
            'default username' => ['default', 'secret', 'secret'],
            'username and password' => ['cake', 'secret', ['cake', 'secret']],
            'empty username' => ['', 'secret', 'secret'],
            'zero username' => ['0', 'secret', ['0', 'secret']],
            'zero password' => ['cake', '0', ['cake', '0']],
        ];
    }

    /**
     * Test the credentials used by both standalone and cluster connections.
     */
    #[DataProvider('authCredentialsProvider')]
    public function testAuthCredentials(?string $username, array|string|false $password, array|string|false $expected): void
    {
        $engine = new class extends RedisEngine {
            public function getAuthCredentials(): mixed
            {
                return $this->authCredentials();
            }
        };
        $engine->setConfig(['username' => $username, 'password' => $password]);

        $this->assertSame($expected, $engine->getAuthCredentials());
    }

    /**
     * testConfigDsnSSLContext method
     */
    public function testConfigDsnSSLContext(): void
    {
        $url = 'redis://localhost:' . $this->port;

        $url .= '?ssl_ca=/tmp/cert.crt';
        $url .= '&ssl_key=/tmp/local.key';
        $url .= '&ssl_cert=/tmp/local.crt';

        Cache::setConfig('redis_dsn', compact('url'));

        $config = Cache::pool('redis_dsn')->getConfig();
        $expecting = [
            'prefix' => 'cake_',
            'duration' => 3600,
            'groups' => [],
            'server' => 'localhost',
            'port' => $this->port,
            'tls' => false,
            'timeout' => 0,
            'persistent' => true,
            'password' => false,
            'database' => 0,
            'unix_socket' => false,
            'host' => 'localhost',
            'scheme' => 'redis',
            'scanCount' => 10,
            'ssl_ca' => '/tmp/cert.crt',
            'ssl_key' => '/tmp/local.key',
            'ssl_cert' => '/tmp/local.crt',
            'readTimeout' => 0,
            'clusterName' => null,
            'nodes' => [],
            'clearUsesFlushDb' => false,
            'failover' => null,
            'allowedClasses' => true,
            'username' => null,
        ];
        $this->assertEquals($expecting, $config);
    }

    /**
     * testConnect method
     */
    public function testConnect(): void
    {
        $Redis = new RedisEngine();
        $this->assertTrue($Redis->init(Cache::pool('redis')->getConfig()));
    }

    /**
     * testConnectTransient method
     */
    public function testConnectTransient(): void
    {
        $Redis = Mockery::mock(RedisEngine::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $phpredis = Mockery::mock(Redis::class);

        $phpredis->shouldReceive('select')
            ->once()
            ->with((int)$Redis->getConfig('database'))
            ->andReturn(true);

        $phpredis->shouldReceive('connect')
            ->once()
            ->with(
                $Redis->getConfig('server'),
                (int)$this->port,
                (int)$Redis->getConfig('timeout'),
            )
            ->andReturn(true);

        $Redis->shouldReceive('_createRedisInstance')
            ->once()
            ->andReturn($phpredis);

        $config = [
            'port' => $this->port,
            'persistent' => false,
        ];
        $this->assertTrue($Redis->init($config + Cache::pool('redis')->getConfig()));

        $Redis = Mockery::mock(RedisEngine::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $phpredis = Mockery::mock(Redis::class);

        $phpredis->shouldReceive('select')
            ->once()
            ->with((int)$Redis->getConfig('database'))
            ->andReturn(true);

        $phpredis->shouldReceive('connect')
            ->once()
            ->with(
                'tls://' . $Redis->getConfig('server'),
                (int)$this->port,
                (int)$Redis->getConfig('timeout'),
            )
            ->andReturn(true);

        $Redis->shouldReceive('_createRedisInstance')
            ->once()
            ->andReturn($phpredis);

        $config = [
            'port' => $this->port,
            'persistent' => false,
            'tls' => true,
        ];
        $this->assertTrue($Redis->init($config + Cache::pool('redis')->getConfig()));
    }

    /**
     * testConnectTransientContext method
     */
    public function testConnectTransientContext(): void
    {
        $Redis = Mockery::mock(RedisEngine::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $phpredis = Mockery::mock(Redis::class);

        $cafile = ROOT . DS . 'vendor' . DS . 'composer' . DS . 'ca-bundle' . DS . 'res' . DS . 'cacert.pem';

        $phpredis->shouldReceive('select')
            ->once()
            ->with((int)$Redis->getConfig('database'))
            ->andReturn(true);

        $phpredis->shouldReceive('connect')
            ->once()
            ->with(
                $Redis->getConfig('server'),
                (int)$this->port,
                (int)$Redis->getConfig('timeout'),
            )
            ->andReturn(true);

        $Redis->shouldReceive('_createRedisInstance')
            ->once()
            ->andReturn($phpredis);

        $config = [
            'port' => $this->port,
            'persistent' => false,
            'ssl_ca' => $cafile, // Will not be used since TLS is not true
        ];
        $this->assertTrue($Redis->init($config + Cache::pool('redis')->getConfig()));
    }

    public function testConnectTransientContextWithTLS(): void
    {
        $Redis = Mockery::mock(RedisEngine::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $phpredis = Mockery::mock(Redis::class);

        $cafile = ROOT . DS . 'vendor' . DS . 'composer' . DS . 'ca-bundle' . DS . 'res' . DS . 'cacert.pem';
        $context = [
            'stream' => [
                'cafile' => $cafile,
            ],
        ];

        $phpredis->shouldReceive('select')
            ->once()
            ->with((int)$Redis->getConfig('database'))
            ->andReturn(true);

        $phpredis->shouldReceive('connect')
            ->once()
            ->with(
                'tls://' . $Redis->getConfig('server'),
                (int)$this->port,
                (int)$Redis->getConfig('timeout'),
                null,
                0,
                0.0,
                $context,
            )
            ->andReturn(true);

        $Redis->shouldReceive('_createRedisInstance')
            ->once()
            ->andReturn($phpredis);

        $config = [
            'port' => $this->port,
            'persistent' => false,
            'ssl_ca' => $cafile,
            'tls' => true,
        ];
        $this->assertTrue($Redis->init($config + Cache::pool('redis')->getConfig()));
    }

    /**
     * testConnectPersistent method
     */
    public function testConnectPersistent(): void
    {
        $Redis = Mockery::mock(RedisEngine::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $phpredis = Mockery::mock(Redis::class);

        $expectedPersistentId = $this->port . $Redis->getConfig('timeout') . $Redis->getConfig('database');

        $phpredis->shouldReceive('select')
            ->once()
            ->with((int)$Redis->getConfig('database'))
            ->andReturn(true);

        $phpredis->shouldReceive('pconnect')
            ->once()
            ->with(
                $Redis->getConfig('server'),
                (int)$this->port,
                (int)$Redis->getConfig('timeout'),
                $expectedPersistentId,
            )
            ->andReturn(true);

        $Redis->shouldReceive('_createRedisInstance')
            ->once()
            ->andReturn($phpredis);

        $config = [
            'port' => $this->port,
        ];
        $this->assertTrue($Redis->init($config + Cache::pool('redis')->getConfig()));

        $Redis = Mockery::mock(RedisEngine::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $phpredis = Mockery::mock(Redis::class);

        $phpredis->shouldReceive('select')
            ->once()
            ->with((int)$Redis->getConfig('database'))
            ->andReturn(true);

        $phpredis->shouldReceive('pconnect')
            ->once()
            ->with(
                'tls://' . $Redis->getConfig('server'),
                (int)$this->port,
                (int)$Redis->getConfig('timeout'),
                $expectedPersistentId,
            )
            ->andReturn(true);

        $Redis->shouldReceive('_createRedisInstance')
            ->once()
            ->andReturn($phpredis);

        $config = [
            'port' => $this->port,
            'tls' => true,
        ];
        $this->assertTrue($Redis->init($config + Cache::pool('redis')->getConfig()));
    }

    /**
     * @return array<string, array{0: string|null, 1: array|string, 2: string}>
     */
    public static function persistentIdUserProvider(): array
    {
        return [
            'password only' => [null, 'secret', ''],
            'default username' => ['default', 'secret', ''],
            'username' => ['cake', 'secret', ':cake'],
            'credentials array as password' => [null, ['cake', 'secret'], ':cake'],
            'associative credentials array as password' => [null, ['user' => 'cake', 'pass' => 'secret'], ':cake'],
            'default user in credentials array' => [null, ['default', 'secret'], ''],
        ];
    }

    /**
     * Test that persistent connections for different ACL users get different ids.
     */
    #[DataProvider('persistentIdUserProvider')]
    public function testConnectPersistentIdIncludesUser(?string $username, array|string $password, string $suffix): void
    {
        $Redis = Mockery::mock(RedisEngine::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $phpredis = Mockery::mock(Redis::class);

        $expectedPersistentId = $this->port . $Redis->getConfig('timeout') . $Redis->getConfig('database') . $suffix;

        $phpredis->shouldReceive('pconnect')
            ->once()
            ->with(
                $Redis->getConfig('server'),
                (int)$this->port,
                (int)$Redis->getConfig('timeout'),
                $expectedPersistentId,
            )
            ->andReturn(true);

        $phpredis->shouldReceive('auth')
            ->once()
            ->andReturn(true);

        $phpredis->shouldReceive('select')
            ->once()
            ->andReturn(true);

        $Redis->shouldReceive('_createRedisInstance')
            ->once()
            ->andReturn($phpredis);

        $config = [
            'port' => $this->port,
            'username' => $username,
            'password' => $password,
        ];
        $this->assertTrue($Redis->init($config + Cache::pool('redis')->getConfig()));
    }

    /**
     * testConnectPersistentContext method
     */
    public function testConnectPersistentContext(): void
    {
        $Redis = Mockery::mock(RedisEngine::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $phpredis = Mockery::mock(Redis::class);

        $expectedPersistentId = $this->port . $Redis->getConfig('timeout') . $Redis->getConfig('database');

        $cafile = ROOT . DS . 'vendor' . DS . 'composer' . DS . 'ca-bundle' . DS . 'res' . DS . 'cacert.pem';

        $phpredis->shouldReceive('select')
            ->once()
            ->with((int)$Redis->getConfig('database'))
            ->andReturn(true);

        $phpredis->shouldReceive('pconnect')
            ->once()
            ->with(
                $Redis->getConfig('server'),
                (int)$this->port,
                (int)$Redis->getConfig('timeout'),
                $expectedPersistentId,
            )
            ->andReturn(true);

        $Redis->shouldReceive('_createRedisInstance')
            ->once()
            ->andReturn($phpredis);

        $config = [
            'port' => $this->port,
            'persistent' => true,
            'ssl_ca' => $cafile, // Will not be used since TLS is not true
        ];
        $this->assertTrue($Redis->init($config + Cache::pool('redis')->getConfig()));
    }

    public function testConnectPersistentContextWithTLS(): void
    {
        $Redis = Mockery::mock(RedisEngine::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $phpredis = Mockery::mock(Redis::class);

        $expectedPersistentId = $this->port . $Redis->getConfig('timeout') . $Redis->getConfig('database');

        $cafile = ROOT . DS . 'vendor' . DS . 'composer' . DS . 'ca-bundle' . DS . 'res' . DS . 'cacert.pem';
        $context = [
            'stream' => [
                'cafile' => $cafile,
            ],
        ];

        $phpredis->shouldReceive('select')
            ->once()
            ->with((int)$Redis->getConfig('database'))
            ->andReturn(true);

        $phpredis->shouldReceive('pconnect')
            ->once()
            ->with(
                'tls://' . $Redis->getConfig('server'),
                (int)$this->port,
                (int)$Redis->getConfig('timeout'),
                $expectedPersistentId,
                0,
                0.0,
                $context,
            )
            ->andReturn(true);

        $Redis->shouldReceive('_createRedisInstance')
            ->once()
            ->andReturn($phpredis);

        $config = [
            'port' => $this->port,
            'persistent' => true,
            'ssl_ca' => $cafile,
            'tls' => true,
        ];
        $this->assertTrue($Redis->init($config + Cache::pool('redis')->getConfig()));
    }

    /**
     * testMultiDatabaseOperations method
     */
    public function testMultiDatabaseOperations(): void
    {
        Cache::setConfig('redisdb0', [
            'engine' => 'Redis',
            'prefix' => 'cake2_',
            'duration' => 3600,
            'persistent' => false,
            'port' => $this->port,
        ]);

        Cache::setConfig('redisdb1', [
            'engine' => 'Redis',
            'database' => 1,
            'prefix' => 'cake2_',
            'duration' => 3600,
            'persistent' => false,
            'port' => $this->port,
        ]);

        $result = Cache::write('save_in_0', true, 'redisdb0');
        $exist = Cache::read('save_in_0', 'redisdb0');
        $this->assertTrue($result);
        $this->assertTrue($exist);

        $result = Cache::write('save_in_1', true, 'redisdb1');
        $this->assertTrue($result);
        $exist = Cache::read('save_in_0', 'redisdb1');
        $this->assertNull($exist);
        $exist = Cache::read('save_in_1', 'redisdb1');
        $this->assertTrue($exist);

        Cache::delete('save_in_0', 'redisdb0');
        $exist = Cache::read('save_in_0', 'redisdb0');
        $this->assertNull($exist);

        Cache::delete('save_in_1', 'redisdb1');
        $exist = Cache::read('save_in_1', 'redisdb1');
        $this->assertNull($exist);

        Cache::drop('redisdb0');
        Cache::drop('redisdb1');
    }

    /**
     * test write numbers method
     */
    public function testWriteNumbers(): void
    {
        Cache::write('test-counter', 1, 'redis');
        $this->assertSame(1, Cache::read('test-counter', 'redis'));

        Cache::write('test-counter', 0, 'redis');
        $this->assertSame(0, Cache::read('test-counter', 'redis'));

        Cache::write('test-counter', -1, 'redis');
        $this->assertSame(-1, Cache::read('test-counter', 'redis'));
    }

    /**
     * testReadAndWriteCache method
     */
    public function testReadAndWriteCache(): void
    {
        $this->_configCache(['duration' => 1]);

        $result = Cache::read('test', 'redis');
        $this->assertNull($result);

        $data = 'this is a test of the emergency broadcasting system';
        $result = Cache::write('test', $data, 'redis');
        $this->assertTrue($result);

        $result = Cache::read('test', 'redis');
        $this->assertSame($data, $result);

        $data = [1, 2, 3];
        $this->assertTrue(Cache::write('array_data', $data, 'redis'));
        $this->assertEquals($data, Cache::read('array_data', 'redis'));

        $result = Cache::write('test', false, 'redis');
        $this->assertTrue($result);

        $result = Cache::read('test', 'redis');
        $this->assertFalse($result);

        $result = Cache::write('test', null, 'redis');
        $this->assertTrue($result);

        $result = Cache::read('test', 'redis');
        $this->assertNull($result);

        Cache::delete('test', 'redis');
    }

    /**
     * Objects are unserialized normally with the default `allowedClasses` of `true`.
     */
    public function testAllowedClassesDefaultAllowsObjects(): void
    {
        $this->_configCache();

        $data = new stdClass();
        $data->foo = 'bar';
        $this->assertTrue(Cache::write('object', $data, 'redis'));

        $result = Cache::read('object', 'redis');
        $this->assertInstanceOf(stdClass::class, $result);
        $this->assertSame('bar', $result->foo);

        Cache::delete('object', 'redis');
    }

    /**
     * Setting `allowedClasses` to `false` blocks object unserialization,
     * yielding an incomplete class instance instead of the original object.
     */
    public function testAllowedClassesFalseBlocksObjects(): void
    {
        $this->_configCache(['allowedClasses' => false]);

        $data = new stdClass();
        $data->foo = 'bar';
        $this->assertTrue(Cache::write('object', $data, 'redis'));

        $result = Cache::read('object', 'redis');
        $this->assertInstanceOf(__PHP_Incomplete_Class::class, $result);

        Cache::delete('object', 'redis');
    }

    /**
     * An array of `allowedClasses` permits only the listed classes; others
     * are returned as incomplete class instances.
     */
    public function testAllowedClassesWhitelist(): void
    {
        $this->_configCache(['allowedClasses' => [stdClass::class]]);

        $allowed = new stdClass();
        $allowed->foo = 'bar';
        $this->assertTrue(Cache::write('allowed', $allowed, 'redis'));
        $this->assertInstanceOf(stdClass::class, Cache::read('allowed', 'redis'));

        $blocked = new DateInterval('PT1S');
        $this->assertTrue(Cache::write('blocked', $blocked, 'redis'));
        $this->assertInstanceOf(__PHP_Incomplete_Class::class, Cache::read('blocked', 'redis'));

        Cache::delete('allowed', 'redis');
        Cache::delete('blocked', 'redis');
    }

    /**
     * Integers keep round-tripping correctly regardless of `allowedClasses`.
     */
    public function testAllowedClassesPreservesScalars(): void
    {
        $this->_configCache(['allowedClasses' => false]);

        $this->assertTrue(Cache::write('int', 42, 'redis'));
        $this->assertSame(42, Cache::read('int', 'redis'));

        $this->assertTrue(Cache::write('array', ['a' => 1, 'b' => 2], 'redis'));
        $this->assertSame(['a' => 1, 'b' => 2], Cache::read('array', 'redis'));

        Cache::delete('int', 'redis');
        Cache::delete('array', 'redis');
    }

    /**
     * Test get with default value
     */
    public function testGetDefaultValue(): void
    {
        $redis = Cache::pool('redis');
        $this->assertFalse($redis->get('nope', false));
        $this->assertNull($redis->get('nope', null));
        $this->assertTrue($redis->get('nope', true));
        $this->assertSame(0, $redis->get('nope', 0));

        $redis->set('yep', 0);
        $this->assertSame(0, $redis->get('yep', false));
    }

    /**
     * Test has
     */
    public function testHas(): void
    {
        $redis = Cache::pool('redis');
        $this->assertFalse($redis->has('nope'));

        $redis->set('yep', 0);
        $this->assertTrue($redis->has('yep'));
    }

    /**
     * testExpiry method
     */
    public function testExpiry(): void
    {
        $this->_configCache(['duration' => 1]);

        $result = Cache::read('test', 'redis');
        $this->assertNull($result);

        $data = 'this is a test of the emergency broadcasting system';
        $result = Cache::write('other_test', $data, 'redis');
        $this->assertTrue($result);

        sleep(2);
        $result = Cache::read('other_test', 'redis');
        $this->assertNull($result);

        $this->_configCache(['duration' => '+1 second']);

        $data = 'this is a test of the emergency broadcasting system';
        $result = Cache::write('other_test', $data, 'redis');
        $this->assertTrue($result);

        sleep(2);
        $result = Cache::read('other_test', 'redis');
        $this->assertNull($result);

        sleep(2);

        $result = Cache::read('other_test', 'redis');
        $this->assertNull($result);

        $this->_configCache(['duration' => '+29 days']);
        $data = 'this is a test of the emergency broadcasting system';
        $result = Cache::write('long_expiry_test', $data, 'redis');
        $this->assertTrue($result);

        sleep(2);
        $result = Cache::read('long_expiry_test', 'redis');
        $expecting = $data;
        $this->assertSame($expecting, $result);
    }

    /**
     * test set ttl parameter
     */
    public function testSetWithTtl(): void
    {
        $this->_configCache(['duration' => 99]);
        $engine = Cache::pool('redis');
        $this->assertNull($engine->get('test'));

        $data = 'this is a test of the emergency broadcasting system';
        $this->assertTrue($engine->set('default_ttl', $data));
        $this->assertTrue($engine->set('int_ttl', $data, 1));
        $this->assertTrue($engine->set('interval_ttl', $data, new DateInterval('PT1S')));

        sleep(2);
        $this->assertNull($engine->get('int_ttl'));
        $this->assertNull($engine->get('interval_ttl'));
        $this->assertSame($data, $engine->get('default_ttl'));
    }

    /**
     * testDeleteCache method
     */
    public function testDeleteCache(): void
    {
        $data = 'this is a test of the emergency broadcasting system';
        $result = Cache::write('delete_test', $data, 'redis');
        $this->assertTrue($result);

        $result = Cache::delete('delete_test', 'redis');
        $this->assertTrue($result);
    }

    /**
     * testDeleteCacheAsync method
     */
    public function testDeleteCacheAsync(): void
    {
        $data = 'this is a test of the emergency broadcasting system';
        $result = Cache::write('delete_async_test', $data, 'redis');
        $this->assertTrue($result);

        $result = Cache::pool('redis')->deleteAsync('delete_async_test');
        $this->assertTrue($result);
    }

    /**
     * testDecrement method
     */
    public function testDecrement(): void
    {
        Cache::delete('test_decrement', 'redis');
        $result = Cache::write('test_decrement', 5, 'redis');
        $this->assertTrue($result);

        $result = Cache::decrement('test_decrement', 1, 'redis');
        $this->assertSame(4, $result);

        $result = Cache::read('test_decrement', 'redis');
        $this->assertSame(4, $result);

        $result = Cache::decrement('test_decrement', 2, 'redis');
        $this->assertSame(2, $result);

        $result = Cache::read('test_decrement', 'redis');
        $this->assertSame(2, $result);
    }

    /**
     * testIncrement method
     */
    public function testIncrement(): void
    {
        Cache::delete('test_increment', 'redis');
        $result = Cache::increment('test_increment', 1, 'redis');
        $this->assertSame(1, $result);

        $result = Cache::read('test_increment', 'redis');
        $this->assertSame(1, $result);

        $result = Cache::increment('test_increment', 2, 'redis');
        $this->assertSame(3, $result);

        $result = Cache::read('test_increment', 'redis');
        $this->assertSame(3, $result);
    }

    /**
     * testIncrementAfterWrite method
     */
    public function testIncrementAfterWrite(): void
    {
        Cache::delete('test_increment', 'redis');
        $result = Cache::write('test_increment', 1, 'redis');
        $this->assertTrue($result);

        $result = Cache::read('test_increment', 'redis');
        $this->assertSame(1, $result);

        $result = Cache::increment('test_increment', 2, 'redis');
        $this->assertSame(3, $result);

        $result = Cache::read('test_increment', 'redis');
        $this->assertSame(3, $result);
    }

    /**
     * Test that increment() and decrement() can live forever.
     */
    public function testIncrementDecrementForvever(): void
    {
        $this->_configCache(['duration' => 0]);
        Cache::delete('test_increment', 'redis');
        Cache::delete('test_decrement', 'redis');

        $result = Cache::increment('test_increment', 1, 'redis');
        $this->assertSame(1, $result);

        $result = Cache::decrement('test_decrement', 1, 'redis');
        $this->assertSame(-1, $result);

        $this->assertSame(1, Cache::read('test_increment', 'redis'));
        $this->assertSame(-1, Cache::read('test_decrement', 'redis'));
    }

    /**
     * Test that increment and decrement set ttls.
     */
    public function testIncrementDecrementExpiring(): void
    {
        $this->_configCache(['duration' => 1]);
        Cache::delete('test_increment', 'redis');
        Cache::delete('test_decrement', 'redis');

        $this->assertSame(1, Cache::increment('test_increment', 1, 'redis'));
        $this->assertSame(-1, Cache::decrement('test_decrement', 1, 'redis'));

        sleep(2);

        $this->assertNull(Cache::read('test_increment', 'redis'));
        $this->assertNull(Cache::read('test_decrement', 'redis'));
    }

    /**
     * test clearing redis.
     */
    public function testClear(): void
    {
        Cache::setConfig('redis2', [
            'engine' => 'Redis',
            'prefix' => 'cake2_',
            'duration' => 3600,
            'port' => $this->port,
        ]);

        Cache::write('some_value', 'cache1', 'redis');
        $result = Cache::clear('redis');
        $this->assertTrue($result);
        $this->assertNull(Cache::read('some_value', 'redis'));

        Cache::write('some_value', 'cache2', 'redis2');
        $result = Cache::clear('redis');
        $this->assertTrue($result);
        $this->assertNull(Cache::read('some_value', 'redis'));
        $this->assertSame('cache2', Cache::read('some_value', 'redis2'));

        Cache::clear('redis2');
    }

    /**
     * test clearing redis.
     */
    public function testClearWithFlush(): void
    {
        Cache::setConfig('redis2', [
            'engine' => 'Redis',
            'prefix' => 'cake2_',
            'duration' => 3600,
            'port' => $this->port,
            'clearUsesFlushDb' => true,
        ]);

        Cache::write('some_value', 'cache1', 'redis2');
        $result = Cache::clear('redis2');
        $this->assertTrue($result);
        $this->assertNull(Cache::read('some_value', 'redis2'));

        Cache::write('some_value', 'cache2', 'redis');
        $result = Cache::clear('redis2');
        $this->assertTrue($result);

        // Both cache prefixes are cleared
        $this->assertNull(Cache::read('some_value', 'redis'));
        $this->assertNull(Cache::read('some_value', 'redis2'));
    }

    /**
     * testClearBlocking method
     */
    public function testClearBlocking(): void
    {
        Cache::setConfig('redis_clear_blocking', [
            'engine' => 'Redis',
            'prefix' => 'cake2_',
            'duration' => 3600,
            'port' => $this->port,
        ]);

        Cache::write('some_value', 'cache1', 'redis_clear_blocking');
        $result = Cache::pool('redis_clear_blocking')->clearBlocking();
        $this->assertTrue($result);
        $this->assertNull(Cache::read('some_value', 'redis_clear_blocking'));

        Cache::write('some_value', 'cache2', 'redis');
        $result = Cache::pool('redis_clear_blocking')->clearBlocking();
        $this->assertTrue($result);
        $this->assertSame('cache2', Cache::read('some_value', 'redis'));
        $this->assertNull(Cache::read('some_value', 'redis_clear_blocking'));
    }

    /**
     * testClearBlocking method
     */
    public function testClearBlockingWithFlush(): void
    {
        Cache::setConfig('redis_clear_blocking', [
            'engine' => 'Redis',
            'prefix' => 'cake2_',
            'duration' => 3600,
            'port' => $this->port,
            'clearUsesFlushDb' => true,
        ]);

        Cache::write('some_value', 'cache1', 'redis');
        $result = Cache::pool('redis_clear_blocking')->clearBlocking();
        $this->assertTrue($result);
        $this->assertNull(Cache::read('some_value', 'redis'));

        Cache::write('some_value', 'cache2', 'redis_clear_blocking');
        $result = Cache::pool('redis_clear_blocking')->clearBlocking();
        $this->assertTrue($result);

        // Both cache prefixes are cleared
        $this->assertNull(Cache::read('some_value', 'redis'));
        $this->assertNull(Cache::read('some_value', 'redis_clear_blocking'));
    }

    /**
     * test that a 0 duration can successfully write.
     */
    public function testZeroDuration(): void
    {
        $this->_configCache(['duration' => 0]);
        $result = Cache::write('test_key', 'written!', 'redis');

        $this->assertTrue($result);
        $result = Cache::read('test_key', 'redis');
        $this->assertSame('written!', $result);
    }

    /**
     * Tests that configuring groups for stored keys return the correct values when read/written
     * Shows that altering the group value is equivalent to deleting all keys under the same
     * group
     */
    public function testGroupReadWrite(): void
    {
        Cache::setConfig('redis_groups', [
            'engine' => 'Redis',
            'duration' => 3600,
            'groups' => ['group_a', 'group_b'],
            'prefix' => 'test_',
            'port' => $this->port,
        ]);
        Cache::setConfig('redis_helper', [
            'engine' => 'Redis',
            'duration' => 3600,
            'prefix' => 'test_',
            'port' => $this->port,
        ]);
        $this->assertTrue(Cache::write('test_groups', 'value', 'redis_groups'));
        $this->assertSame('value', Cache::read('test_groups', 'redis_groups'));

        Cache::increment('group_a', 1, 'redis_helper');
        $this->assertNull(Cache::read('test_groups', 'redis_groups'));
        $this->assertTrue(Cache::write('test_groups', 'value2', 'redis_groups'));
        $this->assertSame('value2', Cache::read('test_groups', 'redis_groups'));

        Cache::increment('group_b', 1, 'redis_helper');
        $this->assertNull(Cache::read('test_groups', 'redis_groups'));
        $this->assertTrue(Cache::write('test_groups', 'value3', 'redis_groups'));
        $this->assertSame('value3', Cache::read('test_groups', 'redis_groups'));
    }

    /**
     * Tests that deleting from a groups-enabled config is possible
     */
    public function testGroupDelete(): void
    {
        Cache::setConfig('redis_groups', [
            'engine' => 'Redis',
            'duration' => 3600,
            'groups' => ['group_a', 'group_b'],
            'port' => $this->port,
        ]);
        $this->assertTrue(Cache::write('test_groups', 'value', 'redis_groups'));
        $this->assertSame('value', Cache::read('test_groups', 'redis_groups'));
        $this->assertTrue(Cache::delete('test_groups', 'redis_groups'));

        $this->assertNull(Cache::read('test_groups', 'redis_groups'));
    }

    /**
     * Test clearing a cache group
     */
    public function testGroupClear(): void
    {
        Cache::setConfig('redis_groups', [
            'engine' => 'Redis',
            'duration' => 3600,
            'groups' => ['group_a', 'group_b'],
            'port' => $this->port,
        ]);

        $this->assertTrue(Cache::write('test_groups', 'value', 'redis_groups'));
        $this->assertTrue(Cache::clearGroup('group_a', 'redis_groups'));
        $this->assertNull(Cache::read('test_groups', 'redis_groups'));

        $this->assertTrue(Cache::write('test_groups', 'value2', 'redis_groups'));
        $this->assertTrue(Cache::clearGroup('group_b', 'redis_groups'));
        $this->assertNull(Cache::read('test_groups', 'redis_groups'));
    }

    /**
     * Test add
     */
    public function testAdd(): void
    {
        Cache::delete('test_add_key', 'redis');

        $result = Cache::add('test_add_key', 'test data', 'redis');
        $this->assertTrue($result);

        $expected = 'test data';
        $result = Cache::read('test_add_key', 'redis');
        $this->assertSame($expected, $result);

        $result = Cache::add('test_add_key', 'test data 2', 'redis');
        $this->assertFalse($result);
    }
}
