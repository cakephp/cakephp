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
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         1.2.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Http;

use Cake\Core\Exception\CakeException;
use Cake\Http\Session;
use Cake\Http\Session\AbstractSession;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use TestApp\Http\Session\TestAppLibSession;
use TestApp\Http\Session\TestWebSession;
use TestPlugin\Http\Session\TestPluginSession;

/**
 * SessionTest class
 */
class SessionTest extends TestCase
{
    /**
     * tearDown method
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        $this->clearPlugins();
        unset($_SESSION);
    }

    /**
     * Test that the session timeout follows DateTime::setTestNow().
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testTimeoutUsesTestClock(): void
    {
        $session = new TestWebSession([
            'timeout' => 1,
            'ini' => [
                'session.use_cookies' => 0,
                'session.use_trans_sid' => 0,
                'session.save_path' => TMP,
            ],
        ]);
        $session->useNativeSession();

        DateTime::setTestNow('2026-01-01 12:00:00');
        $session->start();
        $session->write('foo', 'bar');
        $this->assertSame(DateTime::now()->getTimestamp(), $session->read('Config.time'));
        $session->close();

        DateTime::setTestNow('2026-01-01 12:01:00');
        $session->start();
        $this->assertSame('bar', $session->read('foo'), 'Exactly at the timeout is still valid');
        $session->close();

        DateTime::setTestNow('2026-01-01 12:02:01');
        $session->start();
        $this->assertNull($session->read('foo'), 'Past the timeout the session is destroyed');
        $this->assertSame(DateTime::now()->getTimestamp(), $session->read('Config.time'));

        $session->destroy();
    }

    /**
     * Test that renew() keeps the session ID and data when running on CLI.
     */
    public function testRenewOnCli(): void
    {
        $session = new Session();
        $session->write('foo', 'bar');

        $session->renew();

        $this->assertSame('cli', $session->id());
        $this->assertSame('bar', $session->read('foo'));
    }

    /**
     * Test that renew() does not start a session when there is none.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testRenewWithoutSession(): void
    {
        $_COOKIE = [];
        $_GET = [];

        $session = new TestWebSession([
            'ini' => [
                'session.use_cookies' => 1,
                'session.use_trans_sid' => 0,
            ],
        ]);
        $session->useNativeSession();

        $session->renew();

        $this->assertFalse($session->started());
    }

    /**
     * Test that renew() regenerates the session ID, keeps the data and
     * deletes the old session.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testRenew(): void
    {
        $session = new TestWebSession([
            'ini' => [
                'session.use_cookies' => 0,
                'session.use_trans_sid' => 0,
                'session.save_path' => TMP,
            ],
        ]);
        $session->useNativeSession();
        $session->write('foo', 'bar');
        $oldId = $session->id();
        $session->close();
        $this->assertFileExists(TMP . 'sess_' . $oldId);

        $session->renew();

        $this->assertTrue($session->started());
        $this->assertNotSame($oldId, $session->id());
        $this->assertSame('bar', $session->read('foo'));
        $this->assertFileDoesNotExist(TMP . 'sess_' . $oldId);

        $session->destroy();
    }

    public function testInvalidDefaultsNameException(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('Invalid session defaults name `derp`. Valid values are: php, cake, cache, database.');

        Session::create(['defaults' => 'derp']);
    }

    /**
     * test setting ini properties with Session configuration.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testSessionConfigIniSetting(): void
    {
        $_SESSION = null;

        $this->deprecated(function (): void {
            $config = [
                'cookie' => 'test',
                'checkAgent' => false,
                'timeout' => 86_400,
                'ini' => [
                    'session.referer_check' => 'example.com',
                    'session.use_trans_sid' => false,
                ],
            ];

            Session::create($config);
        }, E_DEPRECATED, '8.4');

        $this->assertSame('', ini_get('session.use_trans_sid'), 'Ini value is incorrect');
        $this->assertSame('example.com', ini_get('session.referer_check'), 'Ini value is incorrect');
        $this->assertSame('test', ini_get('session.name'), 'Ini value is incorrect');
    }

    /**
     * test default `session.gc_maxlifetime` value is set as lifetime if timeout is not present.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testSessionLifetimeIsSetToDefaultPHPIni(): void
    {
        $_SESSION = null;

        ini_set('session.gc_maxlifetime', 1440);

        $config = ['defaults' => 'php'];
        $session = new Session($config);

        $prop = new ReflectionProperty($session, 'lifetime');
        $this->assertSame(1440, $prop->getValue($session));
    }

    /**
     * test setting ini properties with Session configuration with timeout set to zero.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testSessionConfigTimeoutZero(): void
    {
        $_SESSION = null;

        ini_set('session.gc_maxlifetime', 86_400);
        $config = [
            'defaults' => 'php',
            'timeout' => 0,
        ];

        Session::create($config);
        $this->assertSame('86400', ini_get('session.gc_maxlifetime'), 'ini value unchanged when timeout disabled');
    }

    /**
     * test setting ini properties with Session configuration.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testSessionConfigTimeout(): void
    {
        $_SESSION = null;

        ini_set('session.gc_maxlifetime', 86_400);
        $config = [
            'defaults' => 'php',
            'timeout' => 30,
        ];

        Session::create($config);
        $this->assertEquals(30 * 60, ini_get('session.gc_maxlifetime'), 'timeout should set gc maxlifetime');
    }

    /**
     * test session cookie path setting
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testCookiePath(): void
    {
        ini_set('session.cookie_path', '/foo');

        new Session();
        $this->assertSame('/', ini_get('session.cookie_path'));

        new Session(['cookiePath' => '/base']);
        $this->assertSame('/base', ini_get('session.cookie_path'));
    }

    /**
     * testCheck method
     */
    public function testCheck(): void
    {
        $session = new Session();
        $session->write('SessionTestCase', 'value');
        $this->assertTrue($session->check());
        $this->assertTrue($session->check('SessionTestCase'));
        $this->assertFalse($session->check('NotExistingSessionTestCase'));
        $this->assertFalse($session->check('Crazy.foo'));
        $session->write('Crazy.foo', ['bar' => 'baz']);
        $this->assertTrue($session->check('Crazy.foo'));
        $this->assertTrue($session->check('Crazy.foo.bar'));
    }

    /**
     * test read with simple values
     */
    public function testReadSimple(): void
    {
        $session = new Session();
        $session->write('testing', '1,2,3');
        $result = $session->read('testing');
        $this->assertSame('1,2,3', $result);

        $session->write('testing', ['1' => 'one', '2' => 'two', '3' => 'three']);
        $result = $session->read('testing.1');
        $this->assertSame('one', $result);

        $result = $session->read('testing');
        $this->assertEquals(['1' => 'one', '2' => 'two', '3' => 'three'], $result);

        $result = $session->read();
        $this->assertArrayHasKey('testing', $result);

        $session->write('This.is.a.deep.array.my.friend', 'value');
        $result = $session->read('This.is.a.deep.array');
        $this->assertEquals(['my' => ['friend' => 'value']], $result);
    }

    public function testReadEmpty(): void
    {
        $session = new Session();
        $this->assertNull($session->read(''));
    }

    public function testReadFallback(): void
    {
        $_SESSION = null;
        $session = new Session();
        $this->assertSame('default', $session->read('no', 'default'));
    }

    /**
     * Tests read() with defaulting.
     */
    public function testReadDefault(): void
    {
        $session = new Session();
        $this->assertSame('bar', $session->read('foo', 'bar'));
    }

    /**
     * Tests readOrFail()
     */
    public function testReadOrFail(): void
    {
        $session = new Session();
        $session->write('testing', '1,2,3');
        $result = $session->readOrFail('testing');
        $this->assertSame('1,2,3', $result);

        $session->write('testing', ['1' => 'one', '2' => 'two', '3' => 'three']);
        $result = $session->readOrFail('testing.1');
        $this->assertSame('one', $result);
    }

    /**
     * Tests readOrFail() with nonexistent value
     */
    public function testReadOrFailException(): void
    {
        $session = new Session();

        $this->expectException(CakeException::class);

        $session->readOrFail('testing');
    }

    /**
     * Test writing simple keys
     */
    public function testWriteSimple(): void
    {
        $session = new Session();
        $session->write('', 'empty');
        $this->assertSame('empty', $session->read(''));

        $session->write('Simple', ['values']);
        $this->assertEquals(['values'], $session->read('Simple'));
    }

    /**
     * test writing a hash of values
     */
    public function testWriteArray(): void
    {
        $session = new Session();
        $session->write([
            'one' => 1,
            'two' => 2,
            'three' => ['something'],
            'null' => null,
        ]);
        $this->assertSame(1, $session->read('one'));
        $this->assertEquals(['something'], $session->read('three'));
        $this->assertNull($session->read('null'));
    }

    /**
     * Test overwriting a string value as if it were an array.
     */
    public function testWriteOverwriteStringValue(): void
    {
        $session = new Session();
        $session->write('Some.string', 'value');
        $this->assertSame('value', $session->read('Some.string'));

        $session->write('Some.string.array', ['values']);
        $this->assertEquals(['values'], $session->read('Some.string.array'));
    }

    /**
     * Test consuming session data.
     */
    public function testConsume(): void
    {
        $session = new Session();
        $session->write('Some.string', 'value');
        $session->write('Some.array', ['key1' => 'value1', 'key2' => 'value2']);

        $this->assertSame('value', $session->read('Some.string'));

        $value = $session->consume('Some.string');
        $this->assertSame('value', $value);
        $this->assertFalse($session->check('Some.string'));

        $value = $session->consume('');
        $this->assertNull($value);

        $value = $session->consume('Some.array');
        $expected = ['key1' => 'value1', 'key2' => 'value2'];
        $this->assertEquals($expected, $value);
        $this->assertFalse($session->check('Some.array'));
    }

    /**
     * testId method
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testId(): void
    {
        $session = new Session();
        $session->start();
        $result = $session->id();
        $this->assertNotEmpty($result);
        $this->assertSame(session_id(), $result);

        $session->id('MySessionId');
        $this->assertSame('MySessionId', $session->id());
        $this->assertSame('MySessionId', session_id());

        $session->id('');
        $this->assertSame('', session_id());
    }

    /**
     * testStarted method
     */
    public function testStarted(): void
    {
        $session = new Session();
        $this->assertFalse($session->started());
        $this->assertTrue($session->start());
        $this->assertTrue($session->started());
    }

    /**
     * test close method
     */
    public function testCloseNotStarted(): void
    {
        $session = new Session();
        $this->assertTrue($session->start());

        $session->close();
        $this->assertFalse($session->started());
    }

    /**
     * testClear method
     */
    public function testClear(): void
    {
        $session = new Session();
        $session->write('Delete.me', 'Clearing out');

        $session->clear();
        $this->assertFalse($session->check('Delete.me'));
        $this->assertFalse($session->check('Delete'));
    }

    /**
     * testDelete method
     */
    public function testDelete(): void
    {
        $session = new Session();
        $session->write('Delete.me', 'Clearing out');
        $session->delete('Delete.me');
        $this->assertFalse($session->check('Delete.me'));
        $this->assertTrue($session->check('Delete'));

        $session->write('Clearing.sale', 'everything must go');
        $session->delete('');
        $this->assertTrue($session->check('Clearing.sale'));

        $session->delete('Clearing');
        $this->assertFalse($session->check('Clearing.sale'));
        $this->assertFalse($session->check('Clearing'));
    }

    /**
     * test delete
     */
    public function testDeleteEmptyString(): void
    {
        $session = new Session();
        $session->write('', 'empty string');
        $session->delete('');
        $this->assertFalse($session->check(''));
    }

    /**
     * testDestroy method
     */
    public function testDestroy(): void
    {
        $session = new Session();
        $session->start();
        $session->write('bulletProof', 'invincible');
        $session->id('foo');
        $session->destroy();

        $this->assertFalse($session->check('bulletProof'));
    }

    /**
     * testCheckingSavedEmpty method
     */
    public function testCheckingSavedEmpty(): void
    {
        $session = new Session();
        $session->write('SessionTestCase', 0);
        $this->assertTrue($session->check('SessionTestCase'));

        $session->write('SessionTestCase', '0');
        $this->assertTrue($session->check('SessionTestCase'));

        $session->write('SessionTestCase', false);
        $this->assertTrue($session->check('SessionTestCase'));

        $session->write('SessionTestCase');
        $this->assertFalse($session->check('SessionTestCase'));
    }

    /**
     * testCheckKeyWithSpaces method
     */
    public function testCheckKeyWithSpaces(): void
    {
        $session = new Session();
        $session->write('Session Test', 'test');
        $this->assertTrue($session->check('Session Test'));
        $session->delete('Session Test');

        $session->write('Session Test.Test Case', 'test');
        $this->assertTrue($session->check('Session Test.Test Case'));
    }

    public function testCheckEmpty(): void
    {
        $session = new Session();
        $this->assertFalse($session->check());
    }

    /**
     * test key exploitation
     */
    public function testKeyExploit(): void
    {
        $session = new Session();
        $key = "a'] = 1; phpinfo(); \$_SESSION['a";
        $session->write($key, 'haxored');

        $result = $session->read($key);
        $this->assertNull($result);
    }

    /**
     * testReadingSavedEmpty method
     */
    public function testReadingSavedEmpty(): void
    {
        $session = new Session();
        $session->write('', 'empty string');
        $this->assertTrue($session->check(''));
        $this->assertSame('empty string', $session->read(''));

        $session->write('SessionTestCase', 0);
        $this->assertSame(0, $session->read('SessionTestCase'));

        $session->write('SessionTestCase', '0');
        $this->assertSame('0', $session->read('SessionTestCase'));
        $this->assertNotSame(0, $session->read('SessionTestCase'));

        $session->write('SessionTestCase', false);
        $this->assertFalse($session->read('SessionTestCase'));

        $session->write('SessionTestCase');
        $this->assertNull($session->read('SessionTestCase'));
    }

    /**
     * test using a handler from app/Http/Session.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testUsingAppLibsHandler(): void
    {
        static::setAppNamespace();
        $config = [
            'defaults' => 'cake',
            'handler' => [
                'engine' => 'TestAppLibSession',
                'these' => 'are',
                'a few' => 'options',
            ],
        ];

        $session = Session::create($config);
        $this->assertInstanceOf(TestAppLibSession::class, $session->engine());
        $this->assertSame('user', ini_get('session.save_handler'));
        $this->assertEquals(['these' => 'are', 'a few' => 'options'], $session->engine()->options);
    }

    /**
     * test using a handler from a plugin.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testUsingPluginHandler(): void
    {
        static::setAppNamespace();
        $this->loadPlugins(['TestPlugin']);

        $config = [
            'defaults' => 'cake',
            'handler' => [
                'engine' => 'TestPlugin.TestPluginSession',
            ],
        ];

        $session = Session::create($config);
        $this->assertInstanceOf(TestPluginSession::class, $session->engine());
        $this->assertSame('user', ini_get('session.save_handler'));
    }

    /**
     * Tests that it is possible to pass an already made instance as the session engine
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testEngineWithPreMadeInstance(): void
    {
        static::setAppNamespace();
        $engine = new TestAppLibSession();
        $session = new Session(['handler' => ['engine' => $engine]]);
        $this->assertSame($engine, $session->engine());

        $session = new Session();
        $session->engine($engine);
        $this->assertSame($engine, $session->engine());
    }

    public function testEngineIsNull(): void
    {
        $session = new Session();
        $this->assertNull($session->engine());
    }

    /**
     * Tests instantiating a missing engine
     */
    public function testBadEngine(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The class `Derp` does not exist and cannot be used as a session engine');
        $session = new Session();
        $session->engine('Derp');
    }

    /**
     * Test that cookieTimeout matches timeout when unspecified.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testCookieTimeoutFallback(): void
    {
        $config = [
            'defaults' => 'cake',
            'timeout' => 400,
        ];

        new Session($config);
        $this->assertSame('0', ini_get('session.cookie_lifetime'));
        $this->assertSame((string)(400 * 60), ini_get('session.gc_maxlifetime'));
    }

    /**
     * Tests that the cookie name can be changed with configuration
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testSessionName(): void
    {
        new Session(['cookie' => 'made_up_name']);
        $this->assertSame('made_up_name', session_name());
    }

    /**
     * Test that a call of check() starts the session when cookies are disabled in php.ini
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testCheckStartsSessionWithCookiesDisabled(): void
    {
        $_COOKIE = [];
        $_GET = [];

        $session = new TestWebSession([
            'ini' => [
                'session.use_cookies' => 0,
                'session.use_trans_sid' => 0,
            ],
        ]);

        $this->assertFalse($session->started());
        $session->check('something');
        $this->assertTrue($session->started());
    }

    /**
     * Test that a call of check() starts the session when a cookie is already set
     */
    public function testCheckStartsSessionWithCookie(): void
    {
        $_COOKIE[session_name()] = '123abc';
        $_GET = [];

        $session = new TestWebSession([
            'ini' => [
                'session.use_cookies' => 1,
                'session.use_trans_sid' => 0,
            ],
        ]);

        $this->assertFalse($session->started());
        $session->check('something');
        $this->assertTrue($session->started());
    }

    /**
     * Test that a call of check() starts the session when the session ID is passed via URL and session.use_trans_sid is enabled
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testCheckStartsSessionWithSIDinURL(): void
    {
        $_COOKIE = [];
        $_GET[session_name()] = '123abc';

        $this->deprecated(function (): void {
            $session = new TestWebSession([
                'ini' => [
                    'session.use_cookies' => 1,
                    'session.use_trans_sid' => 1,
                ],
            ]);

            $this->assertFalse($session->started());
            $session->check('something');
            $this->assertTrue($session->started());
        }, E_DEPRECATED, '8.4');
    }

    /**
     * Test that a call of check() does not start the session when the session ID is passed via URL and session.use_trans_sid is disabled
     */
    public function testCheckDoesntStartSessionWithoutTransSID(): void
    {
        $_COOKIE = [];
        $_GET[session_name()] = '123abc';

        $session = new TestWebSession([
            'ini' => [
                'session.use_cookies' => 1,
                'session.use_trans_sid' => 0,
            ],
        ]);

        $this->assertFalse($session->started());
        $session->check('something');
        $this->assertFalse($session->started());
    }

    /**
     * test SameSite cookie default is applied to all presets.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testSameSiteDefaultAppliedToAllPresets(): void
    {
        $_SESSION = null;

        ini_set('session.cookie_samesite', '');
        $method = new ReflectionMethod(Session::class, 'defaultConfig');

        $phpConfig = $method->invoke(null, 'php');
        $this->assertSame('Lax', $phpConfig['ini']['session.cookie_samesite']);

        $cakeConfig = $method->invoke(null, 'cake');
        $this->assertSame('Lax', $cakeConfig['ini']['session.cookie_samesite']);
    }

    /**
     * test SameSite cookie default is not applied when already set in php.ini.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testSameSiteDefaultRespectsExistingIniValue(): void
    {
        $_SESSION = null;

        ini_set('session.cookie_samesite', 'Strict');
        $method = new ReflectionMethod(Session::class, 'defaultConfig');
        $config = $method->invoke(null, 'cake');
        $this->assertArrayNotHasKey('session.cookie_samesite', $config['ini']);
    }

    /**
     * test SameSite cookie can be overridden via user config.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testSameSiteDefaultCanBeOverridden(): void
    {
        $_SESSION = null;

        ini_set('session.cookie_samesite', '');
        new Session([
            'defaults' => 'cake',
            'ini' => [
                'session.cookie_samesite' => 'None',
            ],
        ]);
        $this->assertSame('None', ini_get('session.cookie_samesite'));
    }

    /**
     * test setting ini properties with Session configuration after session is created before started.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testSessionConfigTimeoutUpdate(): void
    {
        $_SESSION = null;

        ini_set('session.gc_maxlifetime', 86_400);
        $config = [
            'defaults' => 'php',
        ];

        $session = Session::create($config);
        $session->setSessionLifetime(3540); // 59*60
        $this->assertEquals(59 * 60, ini_get('session.gc_maxlifetime'), 'timeout should set gc maxlifetime');

        $session->start();
        $this->expectException(CakeException::class);
        $session->setSessionLifetime(3600); // 60*60
    }

    public function testRequestResetterClearsData(): void
    {
        $session = new Session();
        $session->write('user', 'first visitor');
        Session::requestResetter()();

        $this->assertFalse(isset($_SESSION));
        $this->assertNull(new Session()->read('user'));
    }

    protected function memoryHandler(?RuntimeException $failure = null): AbstractSession
    {
        return new class ($failure) extends AbstractSession {
            /**
             * @var array<string, string>
             */
            protected array $sessions = [];

            public function __construct(protected ?RuntimeException $failure)
            {
            }

            public function read(string $id): string
            {
                return $this->sessions[$id] ?? '';
            }

            public function write(string $id, string $data): bool
            {
                if ($this->failure !== null) {
                    throw $this->failure;
                }
                $this->sessions[$id] = $data;

                return true;
            }

            public function destroy(string $id): bool
            {
                unset($this->sessions[$id]);

                return true;
            }

            public function gc(int $max_lifetime): int
            {
                return 0;
            }
        };
    }

    #[RunInSeparateProcess]
    public function testRequestResetterDetachesNativeSession(): void
    {
        ini_set('session.use_cookies', '0');
        ini_set('session.cache_limiter', '');
        session_set_save_handler($this->memoryHandler());
        session_start();
        $first = session_id();
        $_SESSION['user'] = 'first visitor';
        Session::requestResetter()();

        $this->assertSame(PHP_SESSION_NONE, session_status());
        $this->assertSame('', session_id());
        session_start();
        $this->assertNotSame($first, session_id());
        $this->assertSame([], $_SESSION);
        session_write_close();

        session_id($first);
        session_start();
        $this->assertSame(['user' => 'first visitor'], $_SESSION, 'The session was written before detaching.');
        session_write_close();
    }

    #[RunInSeparateProcess]
    public function testRequestResetterDetachesWhenWriteFails(): void
    {
        ini_set('session.use_cookies', '0');
        ini_set('session.cache_limiter', '');
        session_set_save_handler($this->memoryHandler(new RuntimeException('Cannot write')));
        session_start();
        $_SESSION['user'] = 'first visitor';

        try {
            Session::requestResetter()();
            $this->fail('Expected the write failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Cannot write', $exception->getMessage());
        }
        $this->assertSame(PHP_SESSION_NONE, session_status());
        $this->assertSame('', session_id());
        $this->assertFalse(isset($_SESSION));
    }
}
