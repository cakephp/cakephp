<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         3.0.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Database;

use Cake\Cache\Engine\NullEngine;
use Cake\Core\App;
use Cake\Database\Connection;
use Cake\Database\Driver;
use Cake\Database\Driver\Sqlite;
use Cake\Database\Driver\Sqlserver;
use Cake\Database\Exception\MissingConnectionException;
use Cake\Database\Exception\MissingDriverException;
use Cake\Database\Exception\MissingExtensionException;
use Cake\Database\Exception\NestedTransactionRollbackException;
use Cake\Database\Query\SelectQuery;
use Cake\Database\Schema\CachedCollection;
use Cake\Database\Schema\Collection;
use Cake\Database\StatementInterface;
use Cake\Datasource\ConnectionManager;
use Cake\Event\EventInterface;
use Cake\Log\Log;
use Cake\Test\TestCase\Database\Driver\BaseDriverTrait;
use Cake\TestSuite\TestCase;
use DateTime;
use Error;
use Exception;
use InvalidArgumentException;
use Mockery;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use TestApp\Database\Driver\DisabledDriver;
use TestApp\Database\Driver\RetryDriver;
use TestApp\Database\Driver\StubDriver;
use TestApp\Database\Driver\TestDriver;
use TestPlugin\Database\Driver\TestDriver as PluginTestDriver;
use function Cake\Core\namespaceSplit;

/**
 * Tests Connection class
 */
class ConnectionTest extends TestCase
{
    /**
     * @var array<string>
     */
    protected array $fixtures = ['core.Things'];

    /**
     * Where the NestedTransactionRollbackException was created.
     *
     * @var int
     */
    protected $rollbackSourceLine = -1;

    /**
     * Internal states of nested transaction.
     *
     * @var array
     */
    protected $nestedTransactionStates = [];

    /**
     * @var bool
     */
    protected $logState;

    /**
     * @var \Cake\Database\Connection
     */
    protected $connection;

    /**
     * @var \Cake\Database\Log\QueryLogger
     */
    protected $defaultLogger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = ConnectionManager::get('test');

        static::setAppNamespace();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->connection->disableSavePoints();

        ConnectionManager::drop('test:read');
        ConnectionManager::dropAlias('test:read');
        Log::reset();
        unset($this->connection);
    }

    /**
     * Auxiliary method to build a mock for a driver so it can be injected into
     * the connection object
     */
    protected function getDriver(): Driver
    {
        return new class extends Driver {
            use BaseDriverTrait;
        };
    }

    /**
     * Tests creating a connection using no driver throws an exception
     */
    public function testNoDriver(): void
    {
        $this->expectException(MissingDriverException::class);
        $this->expectExceptionMessage('Could not find driver `` for connection ``.');
        new Connection([]);
    }

    /**
     * Tests creating a connection using an invalid driver throws an exception
     */
    public function testEmptyDriver(): void
    {
        $this->expectException(Error::class);
        new Connection(['driver' => false]);
    }

    /**
     * Tests creating a connection using an invalid driver throws an exception
     */
    public function testMissingDriver(): void
    {
        $this->expectException(MissingDriverException::class);
        $this->expectExceptionMessage('Could not find driver `\Foo\InvalidDriver` for connection ``.');
        new Connection(['driver' => '\Foo\InvalidDriver']);
    }

    /**
     * Tests trying to use a disabled driver throws an exception
     */
    public function testDisabledDriver(): void
    {
        $this->expectException(MissingExtensionException::class);
        $this->expectExceptionMessageMatches(
            '/Database driver `.+` cannot be used due to a missing PHP extension or unmet dependency\. ' .
            'Requested by connection `custom_connection_name`/',
        );
        $driver = new class extends StubDriver {
            public function enabled(): bool
            {
                return false;
            }
        };
        new Connection(['driver' => $driver, 'name' => 'custom_connection_name']);
    }

    /**
     * Tests that the `driver` option supports the short classname/plugin syntax.
     */
    public function testDriverOptionClassNameSupport(): void
    {
        $connection = new Connection(['driver' => 'TestDriver']);
        $this->assertInstanceOf(TestDriver::class, $connection->getDriver());

        $connection = new Connection(['driver' => 'TestPlugin.TestDriver']);
        $this->assertInstanceOf(PluginTestDriver::class, $connection->getDriver());

        [, $name] = namespaceSplit($this->connection->getDriver()::class);
        $connection = new Connection(['driver' => $name]);
        $this->assertInstanceOf($this->connection->getDriver()::class, $connection->getDriver());
    }

    /**
     * Test providing a unique read config only creates separate drivers.
     */
    public function testDifferentReadDriver(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');
        $config = ConnectionManager::getConfig('test') + ['read' => ['database' => 'read_test.db']];
        $connection = new Connection($config);
        $this->assertNotSame($connection->getDriver(Connection::ROLE_READ), $connection->getDriver(Connection::ROLE_WRITE));
        $this->assertSame(Connection::ROLE_READ, $connection->getDriver(Connection::ROLE_READ)->getRole());
        $this->assertSame(Connection::ROLE_WRITE, $connection->getDriver(Connection::ROLE_WRITE)->getRole());
    }

    /**
     * Test providing a unique write config only creates separate drivers.
     */
    public function testDifferentWriteDriver(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');
        $config = ConnectionManager::getConfig('test') + ['write' => ['database' => 'read_test.db']];
        $connection = new Connection($config);
        $this->assertNotSame($connection->getDriver(Connection::ROLE_READ), $connection->getDriver(Connection::ROLE_WRITE));
        $this->assertSame(Connection::ROLE_READ, $connection->getDriver(Connection::ROLE_READ)->getRole());
        $this->assertSame(Connection::ROLE_WRITE, $connection->getDriver(Connection::ROLE_WRITE)->getRole());
    }

    /**
     * Tests that unique drivers are created if roles are specified even with same config
     */
    public function testSameReadWriteConfig(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');
        $config = ConnectionManager::getConfig('test') + ['read' => ['database' => 'read_test.db'], 'write' => ['database' => 'read_test.db']];
        $connection = new Connection($config);
        $this->assertNotSame($connection->getDriver(Connection::ROLE_READ), $connection->getDriver(Connection::ROLE_WRITE));
        $this->assertSame(Connection::ROLE_READ, $connection->getDriver(Connection::ROLE_READ)->getRole());
        $this->assertSame(Connection::ROLE_WRITE, $connection->getDriver(Connection::ROLE_WRITE)->getRole());
    }

    /**
     * Tests that unique drivers are created if roles are specified even with empty config
     */
    public function testEmptyReadWriteConfig(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');
        $config = ConnectionManager::getConfig('test') + ['read' => [], 'write' => []];
        $connection = new Connection($config);
        $this->assertNotSame($connection->getDriver(Connection::ROLE_READ), $connection->getDriver(Connection::ROLE_WRITE));
        $this->assertSame(Connection::ROLE_READ, $connection->getDriver(Connection::ROLE_READ)->getRole());
        $this->assertSame(Connection::ROLE_WRITE, $connection->getDriver(Connection::ROLE_WRITE)->getRole());
    }

    /**
     * Tests that unique drivers are created if roles are specified even with empty config
     */
    public function testSingleEmptyReadWriteConfig(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');
        $config = ConnectionManager::getConfig('test') + ['read' => []];
        $connection = new Connection($config);
        $this->assertNotSame($connection->getDriver(Connection::ROLE_READ), $connection->getDriver(Connection::ROLE_WRITE));
        $this->assertSame(Connection::ROLE_READ, $connection->getDriver(Connection::ROLE_READ)->getRole());
        $this->assertSame(Connection::ROLE_WRITE, $connection->getDriver(Connection::ROLE_WRITE)->getRole());
    }

    /**
     * Test role-specific config values override defaults
     */
    public function testRoleSpecificOverrides(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');
        $config = ConnectionManager::getConfig('test') + ['log' => true, 'write' => ['database' => 'read_test.db', 'log' => false]];
        $connection = new Connection($config);
        $this->assertNotSame($connection->getDriver(Connection::ROLE_READ), $connection->getDriver(Connection::ROLE_WRITE));
        $this->assertInstanceOf(LoggerInterface::class, $connection->getDriver(Connection::ROLE_READ)->getLogger());
        $this->assertNull($connection->getDriver(Connection::ROLE_WRITE)->getLogger());
    }

    public function testRole(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');
        $config = ConnectionManager::getConfig('test') + ['read' => [], 'write' => []];
        $connection = new Connection($config);
        $this->assertSame(Connection::ROLE_WRITE, $connection->role());

        $config = ['name' => 'test:read'] + $config;
        $connection = new Connection($config);
        $this->assertSame(Connection::ROLE_READ, $connection->role());
    }

    public function testDisabledReadWriteDriver(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');
        $config = ['driver' => DisabledDriver::class] + ConnectionManager::getConfig('test');

        $this->expectException(MissingExtensionException::class);
        new Connection($config);
    }

    /**
     * Tests that connecting with invalid credentials or database name throws an exception
     */
    public function testWrongCredentials(): void
    {
        $config = ConnectionManager::getConfig('test');
        $this->skipIf(isset($config['url']), 'Datasource has dsn, skipping.');
        $connection = new Connection(['database' => '/dev/nonexistent'] + ConnectionManager::getConfig('test'));

        $e = null;
        try {
            $connection->getDriver()->connect();
        } catch (MissingConnectionException $e) {
        }

        $this->assertInstanceOf(MissingConnectionException::class, $e);
        $this->assertStringStartsWith(
            sprintf(
                'Connection to %s could not be established:',
                App::shortName($connection->getDriver()::class, 'Database/Driver'),
            ),
            $e->getMessage(),
        );
        $this->assertInstanceOf('PDOException', $e->getPrevious());
    }

    public function testConnectRetry(): void
    {
        $this->skipIf(!ConnectionManager::get('test')->getDriver() instanceof Sqlserver);

        $connection = new Connection(['driver' => 'RetryDriver']);
        $this->assertInstanceOf(RetryDriver::class, $connection->getDriver());

        try {
            $connection->execute('SELECT 1');
        } catch (MissingConnectionException) {
            $this->assertSame(4, $connection->getDriver()->getConnectRetries());
        }
    }

    /**
     * Tests executing a simple query using bound values
     */
    public function testExecuteWithArguments(): void
    {
        $sql = 'SELECT 1 + ?';
        $statement = $this->connection->execute($sql, [1], ['integer']);
        $result = $statement->fetchAll();
        $this->assertCount(1, $result);
        $this->assertEquals([2], $result[0]);
        $statement->closeCursor();

        $sql = 'SELECT 1 + ? + ? AS total';
        $statement = $this->connection->execute($sql, [2, 3], ['integer', 'integer']);
        $result = $statement->fetchAll('assoc');
        $statement->closeCursor();
        $this->assertCount(1, $result);
        $this->assertEquals(['total' => 6], $result[0]);

        $sql = 'SELECT 1 + :one + :two AS total';
        $statement = $this->connection->execute($sql, ['one' => 2, 'two' => 3], ['one' => 'integer', 'two' => 'integer']);
        $result = $statement->fetchAll('assoc');
        $statement->closeCursor();
        $this->assertCount(1, $result);
        $this->assertEquals(['total' => 6], $result[0]);
    }

    /**
     * Tests executing a query with params and associated types
     */
    public function testExecuteWithArgumentsAndTypes(): void
    {
        $sql = "SELECT '2012-01-01' = ?";
        $statement = $this->connection->execute($sql, [new DateTime('2012-01-01')], ['date']);
        $result = $statement->fetch();
        $statement->closeCursor();
        $this->assertTrue((bool)$result[0]);
    }

    /**
     * Tests that passing a unknown value to a query throws an exception
     */
    public function testExecuteWithMissingType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $sql = 'SELECT ?';
        $this->connection->execute($sql, [new DateTime('2012-01-01')], ['bar']);
    }

    /**
     * Tests executing a query with no params also works
     */
    public function testExecuteWithNoParams(): void
    {
        $sql = 'SELECT 1';
        $statement = $this->connection->execute($sql);
        $result = $statement->fetch();
        $this->assertCount(1, $result);
        $this->assertEquals([1], $result);
        $statement->closeCursor();
    }

    /**
     * Tests it is possible to insert data into a table using matching types by key name
     */
    public function testInsertWithMatchingTypes(): void
    {
        $data = ['id' => '3', 'title' => 'a title', 'body' => 'a body'];
        $result = $this->connection->insert(
            'things',
            $data,
            ['id' => 'integer', 'title' => 'string', 'body' => 'string'],
        );
        $this->assertInstanceOf(StatementInterface::class, $result);
        $result->closeCursor();
        $result = $this->connection->execute('SELECT * from things where id = 3');
        $rows = $result->fetchAll('assoc');
        $this->assertCount(1, $rows);
        $result->closeCursor();
        $this->assertEquals($data, $rows[0]);
    }

    /**
     * Tests insertQuery
     */
    public function testInsertQuery(): void
    {
        $data = ['id' => '3', 'title' => 'a title', 'body' => 'a body'];
        $query = $this->connection->insertQuery(
            'things',
            $data,
            ['id' => 'integer', 'title' => 'string', 'body' => 'string'],
        );
        $result = $query->execute();
        $this->assertInstanceOf(StatementInterface::class, $result);
        $result->closeCursor();

        $result = $this->connection->execute('SELECT * from things where id = 3');
        $row = $result->fetch('assoc');
        $result->closeCursor();
        $this->assertEquals($data, $row);
    }

    /**
     * Tests it is possible to insert data into a table using matching types by array position
     */
    public function testInsertWithPositionalTypes(): void
    {
        $data = ['id' => '3', 'title' => 'a title', 'body' => 'a body'];
        $result = $this->connection->insert(
            'things',
            $data,
            ['integer', 'string', 'string'],
        );
        $result->closeCursor();
        $this->assertInstanceOf(StatementInterface::class, $result);
        $result = $this->connection->execute('SELECT * from things where id  = 3');
        $rows = $result->fetchAll('assoc');
        $result->closeCursor();
        $this->assertCount(1, $rows);
        $this->assertEquals($data, $rows[0]);
    }

    /**
     * Tests an statement class can be reused for multiple executions
     */
    public function testStatementReusing(): void
    {
        $total = $this->connection->execute('SELECT COUNT(*) AS total FROM things');
        $result = $total->fetch('assoc');
        $this->assertEquals(2, $result['total']);
        $total->closeCursor();

        $total->execute();
        $result = $total->fetch('assoc');
        $this->assertEquals(2, $result['total']);
        $total->closeCursor();

        $result = $this->connection->execute('SELECT title, body  FROM things');
        $row = $result->fetch('assoc');
        $this->assertSame('a title', $row['title']);
        $this->assertSame('a body', $row['body']);

        $row = $result->fetch('assoc');
        $result->closeCursor();
        $this->assertSame('another title', $row['title']);
        $this->assertSame('another body', $row['body']);

        $result->execute();
        $row = $result->fetch('assoc');
        $result->closeCursor();
        $this->assertSame('a title', $row['title']);
    }

    /**
     * Tests that it is possible to pass PDO constants to the underlying statement
     * object for using alternate fetch types
     */
    public function testStatementFetchObject(): void
    {
        $statement = $this->connection->execute('SELECT title, body  FROM things');
        $row = $statement->fetch(PDO::FETCH_OBJ);
        $this->assertSame('a title', $row->title);
        $this->assertSame('a body', $row->body);
        $statement->closeCursor();
    }

    /**
     * Tests rows can be updated without specifying any conditions nor types
     */
    public function testUpdateWithoutConditionsNorTypes(): void
    {
        $title = 'changed the title!';
        $body = 'changed the body!';
        $this->connection->update('things', ['title' => $title, 'body' => $body]);
        $result = $this->connection->execute('SELECT * FROM things WHERE title = ? AND body = ?', [$title, $body]);
        $this->assertCount(2, $result->fetchAll());
        $result->closeCursor();
    }

    /**
     * Tests it is possible to use key => value conditions for update
     */
    public function testUpdateWithConditionsNoTypes(): void
    {
        $title = 'changed the title!';
        $body = 'changed the body!';
        $this->connection->update('things', ['title' => $title, 'body' => $body], ['id' => 2]);
        $result = $this->connection->execute('SELECT * FROM things WHERE title = ? AND body = ?', [$title, $body]);
        $this->assertCount(1, $result->fetchAll());
        $result->closeCursor();
    }

    /**
     * Tests it is possible to use key => value and string conditions for update
     */
    public function testUpdateWithConditionsCombinedNoTypes(): void
    {
        $title = 'changed the title!';
        $body = 'changed the body!';
        $this->connection->update('things', ['title' => $title, 'body' => $body], ['id' => 2, 'body is not null']);
        $result = $this->connection->execute('SELECT * FROM things WHERE title = ? AND body = ?', [$title, $body]);
        $this->assertCount(1, $result->fetchAll());
        $result->closeCursor();
    }

    /**
     * Tests you can bind types to update values
     */
    public function testUpdateWithTypes(): void
    {
        $title = 'changed the title!';
        $body = new DateTime('2012-01-01');
        $values = compact('title', 'body');
        $this->connection->update('things', $values, [], ['body' => 'date']);
        $result = $this->connection->execute('SELECT * FROM things WHERE title = :title AND body = :body', $values, ['body' => 'date']);
        $rows = $result->fetchAll('assoc');
        $this->assertCount(2, $rows);
        $this->assertSame('2012-01-01', $rows[0]['body']);
        $this->assertSame('2012-01-01', $rows[1]['body']);
        $result->closeCursor();
    }

    /**
     * Tests you can bind types to update values
     */
    public function testUpdateWithConditionsAndTypes(): void
    {
        $title = 'changed the title!';
        $body = new DateTime('2012-01-01');
        $values = compact('title', 'body');
        $this->connection->update('things', $values, ['id' => '1'], ['body' => 'date', 'id' => 'integer']);
        $result = $this->connection->execute('SELECT * FROM things WHERE title = :title AND body = :body', $values, ['body' => 'date']);
        $rows = $result->fetchAll('assoc');
        $this->assertCount(1, $rows);
        $this->assertSame('2012-01-01', $rows[0]['body']);
        $result->closeCursor();
    }

    /**
     * Tests you can bind types to update values
     */
    public function testUpdateQueryWithConditionsAndTypes(): void
    {
        $title = 'changed the title!';
        $body = new DateTime('2012-01-01');
        $values = compact('title', 'body');
        $query = $this->connection->updateQuery('things', $values, ['id' => '1'], ['body' => 'date', 'id' => 'integer']);
        $query->execute()->closeCursor();

        $result = $this->connection->execute('SELECT * FROM things WHERE title = :title AND body = :body', $values, ['body' => 'date']);
        $row = $result->fetch('assoc');
        $this->assertSame('2012-01-01', $row['body']);
        $result->closeCursor();
    }

    /**
     * Tests delete from table with no conditions
     */
    public function testDeleteNoConditions(): void
    {
        $this->connection->delete('things');
        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(0, $result->fetchAll());
        $result->closeCursor();
    }

    /**
     * Tests delete from table with conditions
     */
    public function testDeleteWithConditions(): void
    {
        $this->connection->delete('things', ['id' => '1'], ['id' => 'integer']);
        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(1, $result->fetchAll());
        $result->closeCursor();

        $this->connection->delete('things', ['id' => '2'], ['id' => 'integer']);
        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(0, $result->fetchAll());
        $result->closeCursor();
    }

    /**
     * Tests delete from table with conditions
     */
    public function testDeleteQuery(): void
    {
        $query = $this->connection->deleteQuery('things', ['id' => '1'], ['id' => 'integer']);
        $query->execute()->closeCursor();
        $result = $this->connection->execute('SELECT * FROM things');
        $result->closeCursor();

        $query = $this->connection->deleteQuery('things')->where(['id' => 2], ['id' => 'integer']);
        $query->execute()->closeCursor();
        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(0, $result->fetchAll());
        $result->closeCursor();
    }

    /**
     * Test basic selectQuery behavior
     */
    public function testSelectQuery(): void
    {
        $query = $this->connection->selectQuery(['*'], 'things');
        $statement = $query->execute();
        $row = $statement->fetchAssoc();
        $statement->closeCursor();

        $this->assertArrayHasKey('title', $row);
        $this->assertArrayHasKey('body', $row);
    }

    /**
     * Tests that it is possible to use simple database transactions
     */
    public function testSimpleTransactions(): void
    {
        $this->connection->begin();
        $this->assertTrue($this->connection->getDriver()->inTransaction());
        $this->connection->delete('things', ['id' => 1]);
        $this->connection->rollback();
        $this->assertFalse($this->connection->getDriver()->inTransaction());
        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(2, $result->fetchAll());
        $result->closeCursor();

        $this->connection->begin();
        $this->assertTrue($this->connection->getDriver()->inTransaction());
        $this->connection->delete('things', ['id' => 1]);
        $this->connection->commit();
        $this->assertFalse($this->connection->getDriver()->inTransaction());
        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(1, $result->fetchAll());
    }

    /**
     * Tests that the destructor of Connection generates a warning log
     * when transaction is not closed
     */
    public function testDestructorWithUncommittedTransaction(): void
    {
        $driver = $this->getDriver();
        $connection = new Connection(['driver' => $driver]);
        $connection->begin();
        $this->assertTrue($connection->inTransaction());

        $logger = Mockery::mock(AbstractLogger::class);
        $logger->shouldReceive('log')
            ->once()
            ->withArgs(function (...$args): bool {
                return isset($args[0], $args[1])
                    && $args[0] === 'warning'
                    && str_contains((string)$args[1], 'The connection is going to be closed');
            });

        $errorConfig = Log::getConfig('error');
        Log::drop('error');
        Log::setConfig('error', $logger);

        try {
            // Destroy the connection
            unset($connection);
        } finally {
            Log::drop('error');
            if ($errorConfig !== null) {
                Log::setConfig('error', $errorConfig);
            }
        }
    }

    /**
     * Tests that it is possible to use virtualized nested transaction
     * with early rollback algorithm
     */
    public function testVirtualNestedTransaction(): void
    {
        //starting 3 virtual transaction
        $this->connection->begin();
        $this->connection->begin();
        $this->connection->begin();
        $this->assertTrue($this->connection->getDriver()->inTransaction());

        $this->connection->delete('things', ['id' => 1]);
        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(1, $result->fetchAll());

        $this->connection->commit();
        $this->assertTrue($this->connection->getDriver()->inTransaction());
        $this->connection->rollback();
        $this->assertFalse($this->connection->getDriver()->inTransaction());

        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(2, $result->fetchAll());
    }

    /**
     * Tests that it is possible to use virtualized nested transaction
     * with early rollback algorithm
     */
    public function testVirtualNestedTransaction2(): void
    {
        //starting 3 virtual transaction
        $this->connection->begin();
        $this->connection->begin();
        $this->connection->begin();

        $this->connection->delete('things', ['id' => 1]);
        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(1, $result->fetchAll());
        $this->connection->rollback();

        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(2, $result->fetchAll());
    }

    /**
     * Tests that it is possible to use virtualized nested transaction
     * with early rollback algorithm
     */

    public function testVirtualNestedTransaction3(): void
    {
        //starting 3 virtual transaction
        $this->connection->begin();
        $this->connection->begin();
        $this->connection->begin();

        $this->connection->delete('things', ['id' => 1]);
        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(1, $result->fetchAll());
        $this->connection->commit();
        $this->connection->commit();
        $this->connection->commit();

        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(1, $result->fetchAll());
    }

    /**
     * Tests that it is possible to real use  nested transactions
     */
    public function testSavePoints(): void
    {
        $this->connection->enableSavePoints(true);
        $this->skipIf(!$this->connection->isSavePointsEnabled(), "Database driver doesn't support save points");

        $this->connection->begin();
        $this->connection->delete('things', ['id' => 1]);

        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(1, $result->fetchAll());

        $this->connection->begin();
        $this->connection->delete('things', ['id' => 2]);
        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(0, $result->fetchAll());

        $this->connection->rollback();
        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(1, $result->fetchAll());

        $this->connection->rollback();
        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(2, $result->fetchAll());
    }

    /**
     * Tests that it is possible to real use  nested transactions
     */

    public function testSavePoints2(): void
    {
        $this->connection->enableSavePoints(true);
        $this->skipIf(!$this->connection->isSavePointsEnabled(), "Database driver doesn't support save points");

        $this->connection->begin();
        $this->connection->delete('things', ['id' => 1]);

        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(1, $result->fetchAll());

        $this->connection->begin();
        $this->connection->delete('things', ['id' => 2]);
        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(0, $result->fetchAll());

        $this->connection->rollback();
        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(1, $result->fetchAll());

        $this->connection->commit();
        $result = $this->connection->execute('SELECT * FROM things');
        $this->assertCount(1, $result->fetchAll());
    }

    /**
     * Tests inTransaction()
     */
    public function testInTransaction(): void
    {
        $this->connection->begin();
        $this->assertTrue($this->connection->inTransaction());

        $this->connection->begin();
        $this->assertTrue($this->connection->inTransaction());

        $this->connection->commit();
        $this->assertTrue($this->connection->inTransaction());

        $this->connection->commit();
        $this->assertFalse($this->connection->inTransaction());

        $this->assertFalse($this->connection->commit());
        $this->assertFalse($this->connection->inTransaction());

        $this->connection->begin();
        $this->assertTrue($this->connection->inTransaction());

        $this->connection->begin();
        $this->connection->rollback();
        $this->assertFalse($this->connection->inTransaction());
    }

    /**
     * Tests inTransaction() with save points
     */
    public function testInTransactionWithSavePoints(): void
    {
        $this->skipIf(
            $this->connection->getDriver() instanceof Sqlserver,
            'SQLServer fails when this test is included.',
        );
        $this->connection->enableSavePoints(false);
        $this->assertFalse($this->connection->isSavePointsEnabled());

        $this->connection->enableSavePoints(true);
        $this->skipIf(!$this->connection->isSavePointsEnabled(), "Database driver doesn't support save points");
        $this->assertTrue($this->connection->isSavePointsEnabled());

        $this->connection->begin();
        $this->assertTrue($this->connection->inTransaction());

        $this->connection->begin();
        $this->assertTrue($this->connection->inTransaction());

        $this->connection->commit();
        $this->assertTrue($this->connection->inTransaction());

        $this->connection->commit();
        $this->assertFalse($this->connection->inTransaction());

        $this->connection->begin();
        $this->assertTrue($this->connection->inTransaction());

        $this->connection->begin();
        $this->connection->rollback();
        $this->assertTrue($this->connection->inTransaction());

        $this->connection->rollback();
        $this->assertFalse($this->connection->inTransaction());
    }

    /**
     * Tests setting and getting the cacher object
     */
    public function testGetAndSetCacher(): void
    {
        $cacher = new NullEngine();
        $this->connection->setCacher($cacher);
        $this->assertSame($cacher, $this->connection->getCacher());
    }

    /**
     * Tests that the transactional method will start and commit a transaction
     * around some arbitrary function passed as argument
     */
    public function testTransactionalSuccess(): void
    {
        $driver = $this->getDriver();
        $connection = new class (['driver' => $driver]) extends Connection {
            public bool $beginIsCalled = false;
            public bool $commitIsCalled = false;

            public function begin(): void
            {
                $this->beginIsCalled = true;
            }

            public function commit(): bool
            {
                $this->commitIsCalled = true;

                return true;
            }
        };
        $result = $connection->transactional(function ($conn) use ($connection): string {
            $this->assertSame($connection, $conn);

            return 'thing';
        });
        $this->assertSame('thing', $result);
        $this->assertTrue($connection->beginIsCalled);
        $this->assertTrue($connection->commitIsCalled);
    }

    /**
     * Tests that the transactional method will rollback the transaction if false
     * is returned from the callback
     */
    public function testTransactionalFail(): void
    {
        $driver = $this->getDriver();
        $connection = new class (['driver' => $driver]) extends Connection {
            public bool $beginIsCalled = false;
            public bool $rollbackIsCalled = false;

            public function commit(): bool
            {
                throw new Exception('Should not be called');
            }

            public function begin(): void
            {
                $this->beginIsCalled = true;
            }

            public function rollback(?bool $toBeginning = null): bool
            {
                $this->rollbackIsCalled = true;

                return true;
            }
        };
        $result = $connection->transactional(function ($conn) use ($connection): bool {
            $this->assertSame($connection, $conn);

            return false;
        });
        $this->assertFalse($result);
        $this->assertTrue($connection->beginIsCalled);
        $this->assertTrue($connection->rollbackIsCalled);
    }

    /**
     * Tests that the transactional method will rollback the transaction
     * and throw the same exception if the callback raises one
     *
     * @throws \InvalidArgumentException
     */
    public function testTransactionalWithException(): void
    {
        $driver = $this->getDriver();
        $connection = new class (['driver' => $driver]) extends Connection {
            public bool $beginIsCalled = false;
            public bool $rollbackIsCalled = false;

            public function commit(): bool
            {
                throw new Exception('Should not be called');
            }

            public function begin(): void
            {
                $this->beginIsCalled = true;
            }

            public function rollback(?bool $toBeginning = null): bool
            {
                $this->rollbackIsCalled = true;

                return true;
            }
        };
        try {
            $connection->transactional(function ($conn) use ($connection): void {
                $this->assertSame($connection, $conn);
                throw new InvalidArgumentException();
            });
            $this->fail('The exception from the callback should propagate.');
        } catch (InvalidArgumentException) {
        }
        $this->assertTrue($connection->beginIsCalled);
        $this->assertTrue($connection->rollbackIsCalled);
    }

    /**
     * Tests it is possible to set a schema collection object
     */
    public function testSetSchemaCollection(): void
    {
        $driver = $this->getDriver();
        $connection = new Connection(['driver' => $driver]);

        $schema = $connection->getSchemaCollection();
        $this->assertInstanceOf(Collection::class, $schema);

        $schema = new class ($connection) extends Collection {
        };
        $connection->setSchemaCollection($schema);
        $this->assertSame($schema, $connection->getSchemaCollection());
    }

    /**
     * Test CachedCollection creation with default and custom cache key prefix.
     */
    public function testGetCachedCollection(): void
    {
        $driver = $this->getDriver();

        $connection = new Connection([
            'driver' => $driver,
            'name' => 'default',
            'cacheMetadata' => true,
        ]);

        $schema = $connection->getSchemaCollection();
        $this->assertInstanceOf(CachedCollection::class, $schema);
        $this->assertSame('default_key', $schema->cacheKey('key'));

        $driver = $this->getDriver();
        $connection = new Connection([
            'driver' => $driver,
            'name' => 'default',
            'cacheMetadata' => true,
            'cacheKeyPrefix' => 'foo',
        ]);

        $schema = $connection->getSchemaCollection();
        $this->assertInstanceOf(CachedCollection::class, $schema);
        $this->assertSame('foo_key', $schema->cacheKey('key'));

        // Ensure that the connection was not initialized
        $this->assertFalse($connection->getDriver()->__debugInfo()['connected']);
    }

    /**
     * Tests that allowed nesting of commit/rollback operations doesn't
     * throw any exceptions.
     */
    public function testNestedTransactionRollbackExceptionNotThrown(): void
    {
        $this->connection->transactional(function (): bool {
            $this->connection->transactional(function (): bool {
                return true;
            });

            return true;
        });
        $this->assertFalse($this->connection->inTransaction());

        $this->connection->transactional(function (): bool {
            $this->connection->transactional(function (): bool {
                return true;
            });

            return false;
        });
        $this->assertFalse($this->connection->inTransaction());

        $this->connection->transactional(function (): bool {
            $this->connection->transactional(function (): bool {
                return false;
            });

            return false;
        });
        $this->assertFalse($this->connection->inTransaction());
    }

    /**
     * Tests that not allowed nesting of commit/rollback operations throws
     * a NestedTransactionRollbackException.
     */
    public function testNestedTransactionRollbackExceptionThrown(): void
    {
        $this->rollbackSourceLine = -1;

        $e = null;
        try {
            $this->connection->transactional(function (): bool {
                $this->connection->transactional(function (): bool {
                    return false;
                });
                $this->rollbackSourceLine = __LINE__ - 1;
                if (PHP_VERSION_ID >= 80200) {
                    $this->rollbackSourceLine -= 2;
                }

                return true;
            });

            $this->fail('NestedTransactionRollbackException should be thrown');
        } catch (NestedTransactionRollbackException $e) {
        }

        $trace = $e->getTrace();
        $this->assertEquals(__FILE__, $trace[1]['file']);
        $this->assertEquals($this->rollbackSourceLine, $trace[1]['line']);
    }

    /**
     * Tests more detail about that not allowed nesting of rollback/commit
     * operations throws a NestedTransactionRollbackException.
     */
    public function testNestedTransactionStates(): void
    {
        $this->rollbackSourceLine = -1;
        $this->nestedTransactionStates = [];

        $e = null;
        try {
            $this->connection->transactional(function (): bool {
                $this->pushNestedTransactionState();

                $this->connection->transactional(function (): bool {
                    return true;
                });

                $this->connection->transactional(function (): bool {
                    $this->pushNestedTransactionState();

                    $this->connection->transactional(function (): bool {
                        return false;
                    });
                    $this->rollbackSourceLine = __LINE__ - 1;
                    if (PHP_VERSION_ID >= 80200) {
                        $this->rollbackSourceLine -= 2;
                    }

                    $this->pushNestedTransactionState();

                    return true;
                });

                $this->connection->transactional(function (): bool {
                    return false;
                });

                $this->pushNestedTransactionState();

                return true;
            });

            $this->fail('NestedTransactionRollbackException should be thrown');
        } catch (NestedTransactionRollbackException $e) {
        }

        $this->pushNestedTransactionState();

        $this->assertSame([false, false, true, true, false], $this->nestedTransactionStates);
        $this->assertFalse($this->connection->inTransaction());

        $trace = $e->getTrace();
        $this->assertEquals(__FILE__, $trace[1]['file']);
        $this->assertEquals($this->rollbackSourceLine, $trace[1]['line']);
    }

    /**
     * Helper method to trace nested transaction states.
     */
    public function pushNestedTransactionState(): void
    {
        $method = new ReflectionMethod($this->connection, 'wasNestedTransactionRolledback');
        $this->nestedTransactionStates[] = $method->invoke($this->connection);
    }

    /**
     * Tests that the connection is restablished whenever it is interrupted
     * after having used the connection at least once.
     */
    public function testAutomaticReconnect2(): void
    {
        $conn = clone $this->connection;
        $statement = $conn->execute('SELECT 1');
        $statement->execute();
        $statement->closeCursor();

            $newDriver = $this->createMock(Driver::class);
            $prop = new ReflectionProperty($conn, 'readDriver');
            $prop->setValue($conn, $newDriver);
            $prop = new ReflectionProperty($conn, 'writeDriver');
            $prop->setValue($conn, $newDriver);

        $newDriver->expects($this->exactly(2))
            ->method('execute')
            ->willReturnOnConsecutiveCalls(
                $this->throwException(new Exception('server gone away')),
                $statement,
            );

        $res = $conn->execute('SELECT 1');
        $this->assertInstanceOf(StatementInterface::class, $res);
    }

    /**
     * MySQL 8.0.24+ reports an expired wait_timeout as error 4031 instead of "gone away".
     */
    public function testAutomaticReconnectInactivityTimeout(): void
    {
        $statement = $this->createStub(StatementInterface::class);
        $driver = $this->createMock(Driver::class);
        $driver->method('enabled')->willReturn(true);
        $conn = new Connection(['driver' => $driver]);

        $message = 'SQLSTATE[HY000]: General error: 4031 The client was disconnected by the server because of inactivity. '
            . 'See wait_timeout and interactive_timeout for configuring this behavior.';
        $driver->expects($this->exactly(2))
            ->method('execute')
            ->willReturnOnConsecutiveCalls(
                $this->throwException(new Exception($message)),
                $statement,
            );

        $this->assertSame($statement, $conn->execute('SELECT 1'));
    }

    /**
     * Tests that the connection is not restablished whenever it is interrupted
     * inside a transaction.
     */
    public function testNoAutomaticReconnect(): void
    {
        $conn = clone $this->connection;
        $statement = $conn->execute('SELECT 1');
        $statement->execute();
        $statement->closeCursor();

            $conn->begin();

            $newDriver = $this->createMock(Driver::class);
            $prop = new ReflectionProperty($conn, 'readDriver');
            $prop->setValue($conn, $newDriver);
            $prop = new ReflectionProperty($conn, 'writeDriver');
            $oldDriver = $prop->getValue($conn);
            $prop->setValue($conn, $newDriver);

        $newDriver->expects($this->once())
            ->method('execute')
            ->willThrowException(new Exception('server gone away'));

        try {
            $conn->execute('SELECT 1');
        } catch (Exception $e) {
            $this->assertInstanceOf(Exception::class, $e);
            $prop->setValue($conn, $oldDriver);
            $conn->rollback();
        }
    }

    protected function createDriverMock(): Driver&MockObject
    {
        $driver = $this->createMock(Driver::class);
        $driver->method('enabled')->willReturn(true);

        return $driver;
    }

    /**
     * @return array<string, array{string}>
     */
    public static function writeStatementProvider(): array
    {
        return [
            'insert' => ['INSERT INTO things (title) VALUES (1)'],
            'update' => ['UPDATE things SET title = 1'],
            'delete' => ['DELETE FROM things'],
            'cte' => ['WITH t AS (SELECT 1) DELETE FROM things'],
            'explain' => ['EXPLAIN ANALYZE DELETE FROM things'],
        ];
    }

    /**
     * The server may have run the write before the connection broke, so it must not be sent again.
     */
    #[DataProvider('writeStatementProvider')]
    public function testLostConnectionDoesNotRepeatWrite(string $sql): void
    {
        $driver = $this->createDriverMock();
        $conn = new Connection(['driver' => $driver]);
        $driver->expects($this->once())->method('ping');
        $driver->expects($this->once())
            ->method('execute')
            ->willThrowException(new Exception('server has gone away'));

        $this->expectExceptionMessage('server has gone away');
        $conn->execute($sql);
    }

    public function testLostConnectionDoesNotRepeatWriteQuery(): void
    {
        $driver = $this->createDriverMock();
        $conn = new Connection(['driver' => $driver]);
        $query = $conn->updateQuery('things', ['title' => 'x']);
        $driver->expects($this->once())
            ->method('run')
            ->willThrowException(new Exception('server has gone away'));

        $this->expectExceptionMessage('server has gone away');
        $conn->run($query);
    }

    public function testWriteReconnectsIdleConnection(): void
    {
        $statement = $this->createStub(StatementInterface::class);
        $driver = $this->createDriverMock();
        $conn = new Connection(['driver' => $driver]);
        $driver->expects($this->exactly(2))
            ->method('ping')
            ->willReturnOnConsecutiveCalls(
                $this->throwException(new PDOException('server has gone away')),
                null,
            );
        $driver->expects($this->once())->method('connect');
        $driver->expects($this->once())->method('execute')->willReturn($statement);

        $this->assertSame($statement, $conn->execute('DELETE FROM things'));
    }

    /**
     * Postgres rejects SET TRANSACTION once a query has run, and everything but ROLLBACK after an error.
     */
    public function testWriteInRawTransactionSkipsConnectionCheck(): void
    {
        $statement = $this->createStub(StatementInterface::class);
        $driver = $this->createDriverMock();
        $conn = new Connection(['driver' => $driver]);
        $driver->method('inTransaction')->willReturn(true);
        $driver->expects($this->never())->method('ping');
        $driver->expects($this->once())->method('execute')->willReturn($statement);

        $this->assertSame($statement, $conn->execute('ROLLBACK'));
    }

    /**
     * The connection check must not hide a failing init command.
     */
    public function testWriteReportsFailedInitCommand(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');
        $conn = new Connection([
            'driver' => Sqlite::class,
            'database' => ':memory:',
            'init' => ['SELECT * FROM missing_table'],
        ]);

        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('missing_table');
        $conn->execute('CREATE TABLE things (id INTEGER)');
    }

    public function testDisableConstraintsDoesNotRepeatCallback(): void
    {
        $calls = 0;
        try {
            $this->connection->disableConstraints(function () use (&$calls): void {
                $calls++;
                throw new Exception('server has gone away');
            });
            $this->fail('Exception should be thrown');
        } catch (Exception $e) {
            $this->assertSame('server has gone away', $e->getMessage());
        }
        $this->assertSame(1, $calls);
    }

    public function testRunAndStatementIteration(): void
    {
        $query = new SelectQuery($this->connection);
        $query->select(fields: ['field' => $query->expr('1')]);

        $statement = $this->connection->run($query);
        foreach ($statement as $row) {
            $this->assertEquals(['field' => 1], $row);
        }
    }

    /**
     * Tests that role-specific configs correctly inherit from the shared config.
     */
    public function testRoleConfigInheritance(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');

        $config = [
            'driver' => Sqlite::class,
            'database' => ':memory:',
            'username' => 'default-user',
            'password' => 'default-pass',
            'read' => [
                'username' => 'read-user',
            ],
            'write' => [
                'database' => 'write.db',
            ],
        ];

        $connection = new Connection($config);

        // read test
        $readDriver = $connection->getDriver('read');
        $this->assertSame('read-user', $readDriver->config()['username'], 'Read username should be overridden.');
        $this->assertSame(':memory:', $readDriver->config()['database'], 'Read database should be inherited.');
        $this->assertSame('default-pass', $readDriver->config()['password'], 'Read password should be inherited.');

        // write test
        $writeDriver = $connection->getDriver('write');
        $this->assertSame('write.db', $writeDriver->config()['database'], 'Write database should be overridden.');
        $this->assertSame('default-user', $writeDriver->config()['username'], 'Write username should be inherited.');
    }

    public function testAfterCommitCallbackFiredOnCommit(): void
    {
        $fired = false;
        $this->connection->begin();
        $this->connection->afterCommit(function () use (&$fired): void {
            $fired = true;
        });
        $this->assertFalse($fired);
        $this->connection->commit();
        $this->assertTrue($fired);
    }

    public function testAfterCommitCallbackDiscardedOnRollback(): void
    {
        $fired = false;
        $this->connection->begin();
        $this->connection->afterCommit(function () use (&$fired): void {
            $fired = true;
        });
        $this->connection->rollback();
        $this->assertFalse($fired);

        // Verify callback doesn't leak into subsequent transaction
        $this->connection->begin();
        $this->connection->commit();
        $this->assertFalse($fired);
    }

    public function testAfterCommitExecutesImmediatelyOutsideTransaction(): void
    {
        $fired = false;
        $this->connection->afterCommit(function () use (&$fired): void {
            $fired = true;
        });
        $this->assertTrue($fired);
    }

    public function testAfterCommitCallbacksFireInRegistrationOrder(): void
    {
        $order = [];
        $this->connection->begin();
        $this->connection->afterCommit(function () use (&$order): void {
            $order[] = 'first';
        });
        $this->connection->afterCommit(function () use (&$order): void {
            $order[] = 'second';
        });
        $this->connection->commit();
        $this->assertSame(['first', 'second'], $order);
    }

    public function testAfterCommitCallbacksFiredAfterNestedCommit(): void
    {
        $firedOuter = false;
        $firedInner = false;
        $this->connection->begin();
        $this->connection->afterCommit(function () use (&$firedOuter): void {
            $firedOuter = true;
        });
        $this->connection->begin(); // nested
        $this->connection->afterCommit(function () use (&$firedInner): void {
            $firedInner = true;
        });
        $this->connection->commit(); // commit nested
        $this->assertFalse($firedOuter, 'Outer callback must not fire until outermost commit');
        $this->assertFalse($firedInner, 'Inner callback must not fire until outermost commit');
        $this->connection->commit(); // commit outermost
        $this->assertTrue($firedOuter);
        $this->assertTrue($firedInner);
    }

    public function testAfterCommitCallbacksDiscardedOnNestedRollbackToBeginning(): void
    {
        $fired = false;
        $this->connection->begin();
        $this->connection->begin(); // nested — savepoint
        $this->connection->afterCommit(function () use (&$fired): void {
            $fired = true;
        });
        $this->connection->rollback(true); // rollback to beginning
        $this->assertFalse($fired);
    }

    public function testAfterCommitCallbacksSurviveSavepointRollback(): void
    {
        $this->connection->enableSavePoints();
        $this->skipIf(!$this->connection->isSavePointsEnabled(), 'Driver does not support save points');

        $firedA = false;
        $firedB = false;
        $this->connection->begin();
        $this->connection->afterCommit(function () use (&$firedA): void {
            $firedA = true;
        });
        $this->connection->begin(); // savepoint
        $this->connection->afterCommit(function () use (&$firedB): void {
            $firedB = true;
        });
        $this->connection->rollback(); // rollback savepoint only
        $this->connection->commit(); // commit outermost
        $this->assertTrue($firedA);
        $this->assertTrue($firedB);
    }

    public function testAfterCommitCallbackExceptionStopsExecution(): void
    {
        $secondFired = false;
        $this->connection->begin();
        $this->connection->afterCommit(function (): void {
            throw new RuntimeException('callback failed');
        });
        $this->connection->afterCommit(function () use (&$secondFired): void {
            $secondFired = true;
        });
        try {
            $this->connection->commit();
        } catch (RuntimeException) {
            // Expected
        }
        $this->assertFalse($secondFired, 'Remaining callbacks should not execute when one throws');
    }

    public function testAfterCommitEventFiresOnOuterCommit(): void
    {
        $fired = false;
        $this->connection->getEventManager()->on(
            'Connection.afterCommit',
            function () use (&$fired): void {
                $fired = true;
            },
        );

        $this->connection->begin();
        $this->assertFalse($fired, 'Event must not fire before commit');
        $this->connection->commit();
        $this->assertTrue($fired, 'Event must fire after outermost commit');
    }

    public function testAfterCommitEventNotFiredOnRollback(): void
    {
        $fired = false;
        $this->connection->getEventManager()->on(
            'Connection.afterCommit',
            function () use (&$fired): void {
                $fired = true;
            },
        );

        $this->connection->begin();
        $this->connection->rollback();
        $this->assertFalse($fired);
    }

    public function testAfterCommitEventFiresOnceForNestedTransactions(): void
    {
        $fireCount = 0;
        $this->connection->getEventManager()->on(
            'Connection.afterCommit',
            function () use (&$fireCount): void {
                $fireCount++;
            },
        );

        $this->connection->begin();
        $this->connection->begin(); // nested
        $this->connection->commit(); // commit nested
        $this->assertSame(0, $fireCount, 'Nested commit must not fire the event');
        $this->connection->commit(); // commit outermost
        $this->assertSame(1, $fireCount, 'Event must fire exactly once on outermost commit');
    }

    public function testAfterCommitEventSubjectIsConnection(): void
    {
        $subject = null;
        $this->connection->getEventManager()->on(
            'Connection.afterCommit',
            function (EventInterface $event) use (&$subject): void {
                $subject = $event->getSubject();
            },
        );

        $this->connection->begin();
        $this->connection->commit();

        $this->assertSame($this->connection, $subject);
    }

    public function testAfterCommitEventFiresAfterCallbacks(): void
    {
        $order = [];
        $this->connection->getEventManager()->on(
            'Connection.afterCommit',
            function () use (&$order): void {
                $order[] = 'event';
            },
        );

        $this->connection->begin();
        $this->connection->afterCommit(function () use (&$order): void {
            $order[] = 'callback';
        });
        $this->connection->commit();

        $this->assertSame(['callback', 'event'], $order);
    }
}
