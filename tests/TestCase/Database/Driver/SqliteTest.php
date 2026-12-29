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
namespace Cake\Test\TestCase\Database\Driver;

use Cake\Database\Connection;
use Cake\Database\Driver\Sqlite;
use Cake\Database\Enum\DriverFeature;
use Cake\Database\Query\SelectQuery;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Mockery;
use PDO;
use Pdo\Sqlite as PdoSqlite;
use PHPUnit\Framework\Attributes\DataProvider;

use function Cake\Database\Expression\func;

/**
 * Tests Sqlite driver
 */
class SqliteTest extends TestCase
{
    protected function tearDown(): void
    {
        parent::tearDown();
        ConnectionManager::drop('test_shared_cache');
        ConnectionManager::drop('test_shared_cache2');
    }

    public function testConnectUsesDriverSpecificPdo(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');

        $driver = new class () extends Sqlite {
            public function getConnection(): ?PDO
            {
                return $this->pdo;
            }
        };
        $driver->connect();

        $this->assertInstanceOf(PdoSqlite::class, $driver->getConnection());
    }

    public function testIsInMemory(): void
    {
        $this->assertTrue(new Sqlite()->isInMemory());
        $this->assertTrue(new Sqlite(['database' => 'named', 'mode' => 'memory'])->isInMemory());
        $this->assertFalse(new Sqlite(['database' => 'test.db', 'cache' => 'shared'])->isInMemory());
    }

    /**
     * Test connecting to Sqlite with default configuration
     */
    public function testConnectionConfigDefault(): void
    {
        $driver = Mockery::mock(Sqlite::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $driver->__construct();
        $dsn = 'sqlite::memory:';
        $expected = [
            'persistent' => false,
            'database' => ':memory:',
            'encoding' => 'utf8',
            'cache' => null,
            'mode' => null,
            'username' => null,
            'password' => null,
            'flags' => [],
            'init' => [],
            'mask' => 420,
            'log' => false,
        ];

        $expected['flags'] += [
            PDO::ATTR_PERSISTENT => false,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ];
        $driver->shouldReceive('createPdo')
            ->with($dsn, $expected)
            ->once()
            ->andReturn(Mockery::mock(PDO::class));
        $driver->connect();
    }

    /**
     * Test connecting to Sqlite with custom configuration
     */
    public function testConnectionConfigCustom(): void
    {
        $config = [
            'persistent' => true,
            'host' => 'foo',
            'database' => 'bar.db',
            'flags' => [1 => true, 2 => false],
            'encoding' => 'a-language',
            'init' => ['Execute this', 'this too'],
            'mask' => 0o666,
        ];
        $driver = Mockery::mock(Sqlite::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $driver->__construct($config);
        $dsn = 'sqlite:bar.db';

        $expected = $config;
        $expected += ['username' => null, 'password' => null, 'cache' => null, 'mode' => null, 'log' => false];
        $expected['flags'] += [
            PDO::ATTR_PERSISTENT => true,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ];

        $connection = Mockery::mock('PDO');
        $connection->shouldReceive('exec')->with('Execute this')->once();
        $connection->shouldReceive('exec')->with('this too')->once();

        $driver->shouldReceive('createPdo')
            ->with($dsn, $expected)
            ->once()
            ->andReturn($connection);

        $driver->connect();
    }

    /**
     * Tests creating multiple connections to same db.
     */
    public function testConnectionSharedCached(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');
        ConnectionManager::setConfig('test_shared_cache', [
            'className' => Connection::class,
            'driver' => Sqlite::class,
            'database' => ':memory:',
            'cache' => 'shared',
        ]);

        $connection = ConnectionManager::get('test_shared_cache');
        $this->assertSame([], $connection->getSchemaCollection()->listTables());

        $connection->execute('CREATE TABLE test (test int);');
        $this->assertSame(['test'], $connection->getSchemaCollection()->listTables());

        ConnectionManager::setConfig('test_shared_cache2', [
            'className' => Connection::class,
            'driver' => Sqlite::class,
            'database' => ':memory:',
            'cache' => 'shared',
        ]);
        $connection = ConnectionManager::get('test_shared_cache2');
        $this->assertSame(['test'], $connection->getSchemaCollection()->listTables());
        $this->assertFileDoesNotExist('file::memory:?cache=shared');
    }

    /**
     * Data provider for schemaValue()
     */
    public static function schemaValueProvider(): array
    {
        return [
            [null, 'NULL'],
            [false, 'FALSE'],
            [true, 'TRUE'],
            [3.141_59, '3.14159'],
            ['33', '33'],
            [66, 66],
            [0, 0],
            [10e5, '1000000'],
            ['farts', '"farts"'],
        ];
    }

    /**
     * Test the schemaValue method on Driver.
     */
    #[DataProvider('schemaValueProvider')]
    public function testSchemaValue(mixed $input, mixed $expected): void
    {
        $mock = Mockery::mock(PDO::class)
            ->shouldAllowMockingMethod('quoteIdentifier')
            ->makePartial();
        $mock->shouldReceive('quote')
            ->andReturnUsing(fn($value): string => '"' . $value . '"');

        $driver = Mockery::mock(Sqlite::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $driver->__construct();

        $driver->shouldReceive('createPdo')
            ->andReturn($mock);

        $this->assertEquals($expected, $driver->schemaValue($input));
    }

    /**
     * Tests driver-specific feature support check.
     */
    public function testSupports(): void
    {
        $driver = ConnectionManager::get('test')->getDriver();
        $this->skipIf(!$driver instanceof Sqlite);

        $featureVersions = [
            'cte' => '3.8.3',
            'string-agg' => '3.44.0',
            'window' => '3.28.0',
        ];
        foreach ($featureVersions as $feature => $version) {
            $this->assertSame(
                version_compare($driver->version(), $version, '>='),
                $driver->supports(DriverFeature::from($feature)),
            );
        }

        $this->assertTrue($driver->supports(DriverFeature::DISABLE_CONSTRAINT_WITHOUT_TRANSACTION));
        $this->assertTrue($driver->supports(DriverFeature::SAVEPOINT));
        $this->assertTrue($driver->supports(DriverFeature::TRUNCATE_WITH_CONSTRAINTS));
        $this->assertTrue($driver->supports(DriverFeature::GROUP_CONCAT));
        $this->assertTrue($driver->supports(DriverFeature::INTERSECT));
        $this->assertTrue($driver->supports(DriverFeature::EXCEPT));

        $this->assertFalse($driver->supports(DriverFeature::INTERSECT_ALL));
        $this->assertFalse($driver->supports(DriverFeature::EXCEPT_ALL));
        $this->assertFalse($driver->supports(DriverFeature::JSON));
        $this->assertFalse($driver->supports(DriverFeature::SET_OPERATIONS_ORDER_BY));
    }

    /**
     * Tests string aggregation translation.
     */
    public function testStringAggTranslation(): void
    {
        $driver = Mockery::mock(Sqlite::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $driver->__construct([]);
        $driver->shouldReceive('enabled')->andReturn(true);
        $driver->shouldReceive('connect')->andReturnNull();
        $driver->shouldReceive('getPdo')->andReturn(Mockery::mock(PDO::class));
        $driver->shouldReceive('version')->andReturn('3.43.0');

        $connection = new Connection(['driver' => $driver, 'log' => false]);
        $query = new SelectQuery($connection);
        $query->select([
            'names' => func()->stringAgg('name', ',', ['sort_order' => 'DESC']),
        ])->from('authors');

        $this->assertSame(
            'SELECT (GROUP_CONCAT(name, :param0 ORDER BY sort_order DESC)) AS names FROM authors',
            $query->sql(),
        );
    }

    /**
     * Test of Inconsistency for JSON type field between mysql and sqlite
     */
    public function testJSON(): void
    {
        $connection = ConnectionManager::get('test');
        $this->skipIf(!($connection->getDriver() instanceof Sqlite));
        $this->assertInstanceOf(Connection::class, $connection);

        $connection->execute('CREATE TABLE json_test (id INTEGER PRIMARY KEY, data JSON_TEXT);');
        $table = $this->getTableLocator()->get('json_test');

        $data = ['foo' => 'bar', 'baz' => 1, 'qux' => ['a', 'b', 'c' => true]];
        $entity = $table->newEntity(['data' => $data]);
        $table->save($entity);
        $result = $table->find()->first();
        $this->assertEquals($data, $result->data);
    }

    /**
     * Tests identifier quoting
     */
    public function testQuoteIdentifier(): void
    {
        $driver = new Sqlite();

        $result = $driver->quoteIdentifier('name');
        $expected = '"name"';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Model.*');
        $expected = '"Model".*';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Items.No_ 2');
        $expected = '"Items"."No_ 2"';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Items.No_ 2 thing');
        $expected = '"Items"."No_ 2 thing"';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Items.No_ 2 thing AS thing');
        $expected = '"Items"."No_ 2 thing" AS "thing"';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Items.Item Category Code = :c1');
        $expected = '"Items"."Item Category Code" = :c1';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('MTD()');
        $expected = 'MTD()';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('(sm)');
        $expected = '(sm)';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('name AS x');
        $expected = '"name" AS "x"';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Model.name AS x');
        $expected = '"Model"."name" AS "x"';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Function(Something.foo)');
        $expected = 'Function("Something"."foo")';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Function(SubFunction(Something.foo))');
        $expected = 'Function(SubFunction("Something"."foo"))';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Function(Something.foo) AS x');
        $expected = 'Function("Something"."foo") AS "x"';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('name-with-minus');
        $expected = '"name-with-minus"';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('my-name');
        $expected = '"my-name"';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Foo-Model.*');
        $expected = '"Foo-Model".*';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Team.P%');
        $expected = '"Team"."P%"';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Team.G/G');
        $expected = '"Team"."G/G"';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Model.name as y');
        $expected = '"Model"."name" AS "y"';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('nämé');
        $expected = '"nämé"';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('aßa.nämé');
        $expected = '"aßa"."nämé"';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('aßa.*');
        $expected = '"aßa".*';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Modeß.nämé as y');
        $expected = '"Modeß"."nämé" AS "y"';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Model.näme Datum as y');
        $expected = '"Model"."näme Datum" AS "y"';
        $this->assertSame($expected, $result);
    }

    /**
     * Tests value quoting
     */
    public function testQuote(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');
        $driver = new Sqlite();

        $result = $driver->quote('name');
        $expected = "'name'";
        $this->assertSame($expected, $result);

        $result = $driver->quote('Model.*');
        $expected = "'Model.*'";
        $this->assertSame($expected, $result);

        $result = $driver->quote("O'hare");
        $expected = "'O''hare'";
        $this->assertSame($expected, $result);

        $result = $driver->quote("O''hare");
        $expected = "'O''''hare'";
        $this->assertSame($expected, $result);

        $result = $driver->quote("O\slash");
        $expected = "'O\slash'";
        $this->assertSame($expected, $result);
    }
}
