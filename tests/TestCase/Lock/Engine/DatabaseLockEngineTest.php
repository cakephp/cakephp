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
 * @since         5.5.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Lock\Engine;

use Cake\Database\Connection;
use Cake\Database\Driver\Mysql;
use Cake\Database\Driver\Postgres;
use Cake\Database\Driver\Sqlite;
use Cake\Database\Driver\Sqlserver;
use Cake\Datasource\ConnectionManager;
use Cake\Lock\AcquiredLock;
use Cake\Lock\Engine\DatabaseLockEngine;
use Cake\Lock\Exception\LockException;
use Cake\Lock\Lock;
use Cake\TestSuite\TestCase;
use PDOException;
use stdClass;

/**
 * DatabaseLockEngineTest class
 */
class DatabaseLockEngineTest extends TestCase
{
    /**
     * @var list<string>
     */
    protected array $fixtures = ['core.Articles'];

    protected DatabaseLockEngine $engine;

    /**
     * Engine using a separate database session.
     */
    protected DatabaseLockEngine $otherEngine;

    /**
     * setUp method
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (str_starts_with($this->name(), 'testInit')) {
            return;
        }

        $connection = ConnectionManager::get('test');
        $this->skipIf(
            $connection->getDriver() instanceof Sqlite,
            'SQLite does not support named locks.',
        );

        $this->engine = new DatabaseLockEngine();
        $this->engine->init(['connection' => 'test', 'prefix' => 'cake_test_lock_']);

        $this->otherEngine = new DatabaseLockEngine();
        $this->otherEngine->init([
            'connection' => $this->newConnection(),
            'prefix' => 'cake_test_lock_',
        ]);
    }

    /**
     * tearDown method
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        Lock::drop('database_test');
        if (isset($this->engine)) {
            $this->engine->forceRelease('test-resource');
        }
        if (isset($this->otherEngine)) {
            $this->otherEngine->getConnection()->getDriver()->disconnect();
        }
    }

    /**
     * Create a connection with its own database session.
     */
    protected function newConnection(): Connection
    {
        $config = ConnectionManager::get('test')->config();
        unset($config['name']);

        return new Connection($config);
    }

    /**
     * Test init() fails for SQLite.
     */
    public function testInitUnsupportedDriver(): void
    {
        // A stub, so the test doesn't need the pdo_sqlite extension.
        $connection = $this->createStub(Connection::class);
        $connection->method('getDriver')->willReturn($this->createStub(Sqlite::class));

        $this->expectException(LockException::class);
        $this->expectExceptionMessage('DatabaseLockEngine requires a database with named locks');

        $engine = new DatabaseLockEngine();
        $engine->init(['connection' => $connection]);
    }

    /**
     * Test init() fails for invalid connections.
     */
    public function testInitInvalidConnection(): void
    {
        $this->expectException(LockException::class);
        $this->expectExceptionMessage('DatabaseLockEngine requires a `Cake\Database\Connection` instance, got `stdClass`.');

        $engine = new DatabaseLockEngine();
        $engine->init(['connection' => new stdClass()]);
    }

    /**
     * Test acquire() and release()
     */
    public function testAcquireAndRelease(): void
    {
        $lock = $this->engine->acquire('test-resource', 60);

        $this->assertInstanceOf(AcquiredLock::class, $lock);
        $this->assertSame('test-resource', $lock->getResource());
        $this->assertSame(60, $lock->getTtl());
        $this->assertTrue($this->engine->isLocked('test-resource'));

        $this->assertTrue($this->engine->release($lock));
        $this->assertFalse($this->engine->isLocked('test-resource'));
        $this->assertFalse($this->otherEngine->isLocked('test-resource'));
    }

    /**
     * Test acquire() fails when the same engine already holds the lock.
     */
    public function testAcquireIsNotReentrant(): void
    {
        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);

        $this->assertNull($this->engine->acquire('test-resource', 60));

        $this->assertTrue($lock->release());
        $this->assertFalse($this->otherEngine->isLocked('test-resource'));
    }

    /**
     * Test locks are exclusive between database sessions.
     */
    public function testAcquireFailsFromOtherSession(): void
    {
        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);

        $this->assertTrue($this->otherEngine->isLocked('test-resource'));
        $this->assertNull($this->otherEngine->acquire('test-resource', 60));

        $this->assertTrue($lock->release());

        $other = $this->otherEngine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $other);
        $this->assertTrue($this->engine->isLocked('test-resource'));
        $this->assertNull($this->engine->acquire('test-resource', 60));
        $this->assertTrue($other->release());
    }

    /**
     * Test different resources do not block each other.
     */
    public function testDifferentResources(): void
    {
        $lock1 = $this->engine->acquire('resource-1', 60);
        $lock2 = $this->otherEngine->acquire('resource-2', 60);

        $this->assertInstanceOf(AcquiredLock::class, $lock1);
        $this->assertInstanceOf(AcquiredLock::class, $lock2);

        $this->assertTrue($lock1->release());
        $this->assertTrue($lock2->release());
    }

    /**
     * Test long resource names are supported.
     */
    public function testLongResourceName(): void
    {
        $resource = str_repeat('a', 300);
        $lock = $this->engine->acquire($resource, 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);

        $this->assertTrue($this->otherEngine->isLocked($resource));
        $this->assertFalse($this->otherEngine->isLocked(str_repeat('a', 299) . 'b'));

        $this->assertTrue($lock->release());
        $this->assertFalse($this->otherEngine->isLocked($resource));
    }

    /**
     * Test release() fails with a wrong token or a lock from another engine.
     */
    public function testReleaseFailsWithWrongToken(): void
    {
        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);

        $fake = new AcquiredLock('test-resource', 'wrong-token', 60, microtime(true));
        $this->assertFalse($this->engine->release($fake));
        $this->assertFalse($this->otherEngine->release($lock));
        $this->assertTrue($this->otherEngine->isLocked('test-resource'));

        $this->assertTrue($lock->release());
        $this->assertFalse($this->engine->release($lock));
    }

    /**
     * Test the acquired lock destructor releases the resource.
     */
    public function testAcquiredLockDestructorReleasesResource(): void
    {
        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);
        $this->assertTrue($this->otherEngine->isLocked('test-resource'));

        unset($lock);
        gc_collect_cycles();

        $this->assertFalse($this->otherEngine->isLocked('test-resource'));
    }

    /**
     * Test locks are released when the session ends.
     */
    public function testLockReleasedOnDisconnect(): void
    {
        // pdo_sqlsrv pools connections, so disconnecting doesn't end the session.
        $this->skipIf(
            ConnectionManager::get('test')->getDriver() instanceof Sqlserver,
            'SQL Server keeps the session open in the connection pool.',
        );

        $lock = $this->otherEngine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);
        $this->assertTrue($this->engine->isLocked('test-resource'));

        $this->otherEngine->getConnection()->getDriver()->disconnect();

        // The server may need a moment to clean up the closed session.
        $deadline = microtime(true) + 5;
        while ($this->engine->isLocked('test-resource') && microtime(true) < $deadline) {
            usleep(50_000);
        }
        $this->assertFalse($this->engine->isLocked('test-resource'));
    }

    /**
     * Test refresh()
     */
    public function testRefresh(): void
    {
        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);

        $this->assertTrue($this->engine->refresh($lock, 120));
        $fake = new AcquiredLock('test-resource', 'wrong-token', 60, microtime(true));
        $this->assertFalse($this->engine->refresh($fake));
        $this->assertFalse($this->otherEngine->refresh($lock));

        $lock->release();
        $this->assertFalse($this->engine->refresh($lock));
    }

    /**
     * Test forceRelease()
     */
    public function testForceRelease(): void
    {
        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);

        // Locks of other sessions cannot be released.
        $this->assertFalse($this->otherEngine->forceRelease('test-resource'));
        $this->assertTrue($this->otherEngine->isLocked('test-resource'));

        $this->assertTrue($this->engine->forceRelease('test-resource'));
        $this->assertFalse($this->otherEngine->isLocked('test-resource'));
        $this->assertFalse($lock->release());

        $this->assertTrue($this->engine->forceRelease('not-locked'));
    }

    /**
     * Test acquireBlocking() waits for the lock.
     */
    public function testAcquireBlockingTimeout(): void
    {
        $lock = $this->otherEngine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);

        $start = microtime(true);
        $this->assertNull($this->engine->acquireBlocking('test-resource', 60, 1, 100));
        $this->assertGreaterThanOrEqual(0.9, microtime(true) - $start);

        $lock->release();
        $this->assertInstanceOf(AcquiredLock::class, $this->engine->acquireBlocking('test-resource', 60, 1, 100));
    }

    /**
     * Test acquireBlocking() succeeds right away when the lock is free.
     */
    public function testAcquireBlockingFreeLock(): void
    {
        $start = microtime(true);
        $lock = $this->engine->acquireBlocking('test-resource', 60, 5);
        $this->assertInstanceOf(AcquiredLock::class, $lock);
        $this->assertLessThan(1, microtime(true) - $start);

        // Held by this engine: no waiting on our own lock.
        $start = microtime(true);
        $this->assertNull($this->engine->acquireBlocking('test-resource', 60, 5));
        $this->assertLessThan(1, microtime(true) - $start);

        $lock->release();
    }

    /**
     * Test MySQL lock names contain the database name, as MySQL locks are server-wide.
     */
    public function testMysqlLockNameContainsDatabase(): void
    {
        $connection = ConnectionManager::get('test');
        $this->skipIf(!$connection->getDriver() instanceof Mysql, 'MySQL only.');

        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);

        $name = $connection->config()['database'] . ':cake_test_lock_test-resource';
        $this->assertSame(0, (int)$connection->execute('SELECT IS_FREE_LOCK(?)', [$name])->fetchColumn(0));
        $this->assertSame(1, (int)$connection->execute('SELECT IS_FREE_LOCK(?)', ['cake_test_lock_test-resource'])->fetchColumn(0));

        $lock->release();
    }

    /**
     * Test two engines on the same connection don't both get the lock.
     */
    public function testEnginesSharingConnection(): void
    {
        $engine = new DatabaseLockEngine();
        $engine->init(['connection' => 'test', 'prefix' => 'cake_test_lock_']);

        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);

        $this->assertNull($engine->acquire('test-resource', 60));
        $this->assertFalse($engine->release(new AcquiredLock('test-resource', 'wrong-token', 60, microtime(true))));

        $this->assertTrue($lock->release());
        $this->assertFalse($this->otherEngine->isLocked('test-resource'));
    }

    /**
     * Test a lost connection is noticed, as the database released its locks.
     */
    public function testLockLostOnReconnect(): void
    {
        $this->skipIf(
            ConnectionManager::get('test')->getDriver() instanceof Sqlserver,
            'SQL Server keeps the session open in the connection pool.',
        );

        $lock = $this->otherEngine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);

        // The next query reconnects with a new session.
        $this->otherEngine->getConnection()->getDriver()->disconnect();

        $deadline = microtime(true) + 5;
        while ($this->engine->isLocked('test-resource') && microtime(true) < $deadline) {
            usleep(50_000);
        }

        $this->assertFalse($this->otherEngine->refresh($lock));
        $this->assertFalse($this->otherEngine->isLocked('test-resource'));
        $this->assertFalse($lock->release());

        $again = $this->otherEngine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $again);
        $this->assertTrue($again->release());
    }

    /**
     * Test a failed release keeps the lock tracked, so it can be released later.
     */
    public function testFailedReleaseKeepsLock(): void
    {
        $connection = ConnectionManager::get('test');
        $this->skipIf(!$connection->getDriver() instanceof Postgres, 'Needs aborted transactions (PostgreSQL).');

        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);

        $connection->begin();
        try {
            $connection->execute('SELECT * FROM table_that_does_not_exist');
            $this->fail('Expected the missing table to abort the transaction.');
        } catch (PDOException $e) {
            $this->assertStringContainsString('table_that_does_not_exist', $e->getMessage());
        }

        // Every query fails until the aborted transaction is rolled back.
        $this->assertFalse($lock->release());
        $this->assertTrue($this->otherEngine->isLocked('test-resource'));

        $connection->rollback();
        $this->assertTrue($lock->release());
        $this->assertFalse($this->otherEngine->isLocked('test-resource'));
    }

    /**
     * Test lock queries don't change how the connection reports affected rows.
     */
    public function testLockQueriesKeepRowCounts(): void
    {
        $connection = ConnectionManager::get('test');

        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);
        $this->assertTrue($this->engine->isLocked('test-resource'));
        $this->assertTrue($lock->release());

        $statement = $connection->updateQuery('articles')
            ->set(['title' => 'Locked'])
            ->where(['id' => 1])
            ->execute();
        $this->assertSame(1, $statement->rowCount());
    }

    /**
     * Test usage through the Lock facade.
     */
    public function testLockFacade(): void
    {
        Lock::setConfig('database_test', [
            'className' => 'Database',
            'connection' => 'test',
            'prefix' => 'cake_test_lock_',
        ]);

        $result = Lock::synchronized('test-resource', fn(): bool => $this->otherEngine->isLocked('test-resource'), config: 'database_test');

        $this->assertTrue($result);
        $this->assertFalse($this->otherEngine->isLocked('test-resource'));
    }
}
