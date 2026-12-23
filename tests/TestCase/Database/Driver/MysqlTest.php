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
use Cake\Database\Driver\Mysql;
use Cake\Database\DriverFeatureEnum;
use Cake\Database\Query\SelectQuery;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Mockery;
use PDO;
use Pdo\Mysql as PdoMysql;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;

/**
 * Tests MySQL driver
 */
class MysqlTest extends TestCase
{
    /**
     * setup
     */
    protected function setup(): void
    {
        parent::setUp();
        $config = ConnectionManager::getConfig('test');
        $this->skipIf(!str_contains($config['driver'], 'Mysql'), 'Not using Mysql for test config');
    }

    /**
     * Test connecting to MySQL with default configuration
     */
    public function testConnectionConfigDefault(): void
    {
        $driver = Mockery::mock(Mysql::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $driver->__construct();
        $dsn = 'mysql:host=localhost;port=3306;dbname=cake;charset=utf8mb4';
        $expected = [
            'persistent' => true,
            'host' => 'localhost',
            'username' => 'root',
            'password' => '',
            'database' => 'cake',
            'port' => '3306',
            'flags' => [],
            'encoding' => 'utf8mb4',
            'timezone' => null,
            'init' => [],
            'log' => false,
        ];

        $usebufferedQueryId = PHP_VERSION_ID < 80400 ? PDO::MYSQL_ATTR_USE_BUFFERED_QUERY : PdoMysql::ATTR_USE_BUFFERED_QUERY;
        $expected['flags'] += [
            PDO::ATTR_PERSISTENT => true,
            $usebufferedQueryId => true,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ];

        $driver->shouldReceive('createPdo')
            ->with($dsn, $expected)
            ->once()
            ->andReturn(Mockery::mock(PDO::class));

        $driver->connect();
    }

    /**
     * Test connecting to MySQL with custom configuration
     */
    public function testConnectionConfigCustom(): void
    {
        $initCommandId = PHP_VERSION_ID < 80400 ? PDO::MYSQL_ATTR_INIT_COMMAND : PdoMysql::ATTR_INIT_COMMAND;
        $usebufferedQueryId = PHP_VERSION_ID < 80400 ? PDO::MYSQL_ATTR_USE_BUFFERED_QUERY : PdoMysql::ATTR_USE_BUFFERED_QUERY;
        $config = [
            'persistent' => false,
            'host' => 'foo',
            'database' => 'bar',
            'username' => 'user',
            'password' => 'pass',
            'port' => 3440,
            'flags' => [$initCommandId => 'SET NAMES utf8'],
            'encoding' => null,
            'timezone' => 'Antarctica',
            'init' => [
                'Execute this',
                'this too',
            ],
            'log' => false,
        ];
        $driver = Mockery::mock(Mysql::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $driver->__construct($config);
        $dsn = 'mysql:host=foo;port=3440;dbname=bar';
        $expected = $config;
        $expected['init'][] = "SET time_zone = 'Antarctica'";
        $expected['flags'] += [
            $initCommandId => 'SET NAMES utf8',
            PDO::ATTR_PERSISTENT => false,
            $usebufferedQueryId => true,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ];

        $connection = Mockery::mock('PDO');
        $connection->shouldReceive('exec')->with('Execute this')->once();
        $connection->shouldReceive('exec')->with('this too')->once();
        $connection->shouldReceive('exec')->with("SET time_zone = 'Antarctica'")->once();

        $driver->shouldReceive('createPdo')
            ->with($dsn, $expected)
            ->once()
            ->andReturn($connection);
        $driver->connect();
    }

    /**
     * Test schema
     */
    public function testSchema(): void
    {
        $connection = ConnectionManager::get('test');
        $config = ConnectionManager::getConfig('test');
        $this->assertEquals($config['database'], $connection->getDriver()->schema());
    }

    /**
     * Test isConnected
     */
    public function testIsConnected(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->getDriver()->disconnect();
        $this->assertFalse($connection->getDriver()->isConnected(), 'Not connected now.');

        $connection->getDriver()->connect();
        $this->assertTrue($connection->getDriver()->isConnected(), 'Should be connected.');
    }

    /**
     * The connection check before a write must not reset the state of the previous statement.
     */
    public function testWriteKeepsRowCount(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->execute('CREATE TEMPORARY TABLE row_count_check (id INT)');
        $connection->execute('INSERT INTO row_count_check VALUES (1), (2)');
        $connection->execute('SET @affected = ROW_COUNT()');
        $affected = $connection->execute('SELECT @affected')->fetchColumn(0);
        $connection->execute('DROP TEMPORARY TABLE row_count_check');

        $this->assertSame(2, (int)$affected);
    }

    public function testRollbackTransactionAutoConnect(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->getDriver()->disconnect();

        $driver = $connection->getDriver();
        $this->assertFalse($driver->rollbackTransaction());
        $this->assertTrue($driver->isConnected());
    }

    public function testCommitTransactionAutoConnect(): void
    {
        $connection = ConnectionManager::get('test');
        $driver = $connection->getDriver();

        $this->assertFalse($driver->commitTransaction());
        $this->assertTrue($driver->isConnected());
    }

    /**
     * @param string $dbVersion
     * @param string $expectedVersion
     */
    #[DataProvider('versionStringProvider')]
    public function testVersion($dbVersion, $expectedVersion): void
    {
        $connection = Mockery::mock(PDO::class);
        $connection->shouldReceive('getAttribute')
            ->with(PDO::ATTR_SERVER_VERSION)
            ->once()
            ->andReturn($dbVersion);

        $driver = Mockery::mock(Mysql::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $driver->__construct();

        $driver->shouldReceive('createPdo')
            ->once()
            ->andReturn($connection);

        $result = $driver->version();
        $this->assertSame($expectedVersion, $result);
    }

    public static function versionStringProvider(): array
    {
        return [
            ['10.2.23-MariaDB', '10.2.23-MariaDB'],
            ['5.5.5-10.2.23-MariaDB', '10.2.23-MariaDB'],
            ['5.5.5-10.4.13-MariaDB-1:10.4.13+maria~focal', '10.4.13-MariaDB-1'],
            ['8.0.0', '8.0.0'],
        ];
    }

    /**
     * Tests driver-specific feature support check.
     */
    public function testSupports(): void
    {
        $driver = ConnectionManager::get('test')->getDriver();
        $this->skipIf(!$driver instanceof Mysql);

        $serverType = $driver->isMariadb() ? 'mariadb' : 'mysql';
        $featureVersions = [
            'mysql' => [
                'json' => '5.7.0',
                'cte' => '8.0.0',
                'window' => '8.0.0',
                'string-agg' => '99.0.0',
                'intersect' => '8.0.31',
                'intersect-all' => '8.0.31',
                'except' => '8.0.31',
                'except-all' => '8.0.31',
            ],
            'mariadb' => [
                'json' => '10.2.7',
                'cte' => '10.2.1',
                'window' => '10.2.0',
                'string-agg' => '10.5.0',
                'intersect' => '10.3.0',
                'intersect-all' => '10.5.0',
                'except' => '10.3.0',
                'except-all' => '10.5.0',
            ],
        ];
        foreach ($featureVersions[$serverType] as $feature => $version) {
            $this->assertSame(
                version_compare($driver->version(), $version, '>='),
                $driver->supports(DriverFeatureEnum::from($feature)),
            );
        }

        $this->assertTrue($driver->supports(DriverFeatureEnum::DISABLE_CONSTRAINT_WITHOUT_TRANSACTION));
        $this->assertTrue($driver->supports(DriverFeatureEnum::SAVEPOINT));
        $this->assertTrue($driver->supports(DriverFeatureEnum::GROUP_CONCAT));

        $this->assertFalse($driver->supports(DriverFeatureEnum::TRUNCATE_WITH_CONSTRAINTS));
    }

    /**
     * Tests string aggregation translation for MySQL.
     */
    public function testStringAggTranslationForMysql(): void
    {
        $driver = Mockery::mock(Mysql::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $driver->__construct([]);
        $driver->shouldReceive('enabled')->andReturn(true);
        $driver->shouldReceive('connect')->andReturnNull();
        $driver->shouldReceive('getPdo')->andReturn(Mockery::mock(PDO::class));
        $driver->shouldReceive('version')->andReturn('8.4.0');

        $connection = new Connection(['driver' => $driver, 'log' => false]);
        $query = new SelectQuery($connection);
        $query->select([
            'names' => $query->func()->stringAgg('name', ',', ['sort_order' => 'DESC']),
        ])->from('authors');

        $this->assertSame(
            'SELECT (GROUP_CONCAT(name ORDER BY sort_order DESC SEPARATOR :param0)) AS names FROM authors',
            $query->sql(),
        );
    }

    /**
     * Tests string aggregation translation for MariaDB.
     */
    public function testStringAggTranslationForMariadb(): void
    {
        $driver = Mockery::mock(Mysql::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $driver->__construct([]);
        $reflection = new ReflectionClass($driver);
        $serverType = $reflection->getProperty('serverType');
        $serverType->setValue($driver, 'mariadb');
        $driver->shouldReceive('enabled')->andReturn(true);
        $driver->shouldReceive('connect')->andReturnNull();
        $driver->shouldReceive('getPdo')->andReturn(Mockery::mock(PDO::class));
        $driver->shouldReceive('version')->andReturn('10.5.0');

        $connection = new Connection(['driver' => $driver, 'log' => false]);
        $query = new SelectQuery($connection);
        $query->select([
            'names' => $query->func()->stringAgg('name', ',', ['sort_order' => 'DESC']),
        ])->from('authors');

        $this->assertSame(
            'SELECT (STRING_AGG(name, :param0 ORDER BY sort_order DESC)) AS names FROM authors',
            $query->sql(),
        );
    }

    /**
     * Tests identifier quoting
     */
    public function testQuoteIdentifier(): void
    {
        $driver = new Mysql();

        $result = $driver->quoteIdentifier('name');
        $expected = '`name`';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Model.*');
        $expected = '`Model`.*';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Items.No_ 2');
        $expected = '`Items`.`No_ 2`';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Items.No_ 2 thing');
        $expected = '`Items`.`No_ 2 thing`';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Items.No_ 2 thing AS thing');
        $expected = '`Items`.`No_ 2 thing` AS `thing`';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Items.Item Category Code = :c1');
        $expected = '`Items`.`Item Category Code` = :c1';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('MTD()');
        $expected = 'MTD()';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('(sm)');
        $expected = '(sm)';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('name AS x');
        $expected = '`name` AS `x`';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Model.name AS x');
        $expected = '`Model`.`name` AS `x`';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Function(Something.foo)');
        $expected = 'Function(`Something`.`foo`)';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Function(SubFunction(Something.foo))');
        $expected = 'Function(SubFunction(`Something`.`foo`))';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Function(Something.foo) AS x');
        $expected = 'Function(`Something`.`foo`) AS `x`';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('COUNT(DISTINCT Something.foo)');
        $expected = 'COUNT(DISTINCT `Something`.`foo`)';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('count(distinct foo) AS x');
        $expected = 'count(DISTINCT `foo`) AS `x`';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('COUNT(`id`) AS `n`');
        $expected = 'COUNT(`id`) AS `n`';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('name-with-minus');
        $expected = '`name-with-minus`';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('my-name');
        $expected = '`my-name`';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Foo-Model.*');
        $expected = '`Foo-Model`.*';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Team.P%');
        $expected = '`Team`.`P%`';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Team.G/G');
        $expected = '`Team`.`G/G`';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Model.name as y');
        $expected = '`Model`.`name` AS `y`';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('nämé');
        $expected = '`nämé`';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('aßa.nämé');
        $expected = '`aßa`.`nämé`';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('aßa.*');
        $expected = '`aßa`.*';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Modeß.nämé as y');
        $expected = '`Modeß`.`nämé` AS `y`';
        $this->assertSame($expected, $result);

        $result = $driver->quoteIdentifier('Model.näme Datum as y');
        $expected = '`Model`.`näme Datum` AS `y`';
        $this->assertSame($expected, $result);
    }

    /**
     * Tests value quoting
     */
    public function testQuote(): void
    {
        $driver = ConnectionManager::get('test')->getDriver();
        $this->skipIf(!$driver instanceof Mysql);

        $result = $driver->quote('name');
        $expected = "'name'";
        $this->assertEquals($expected, $result);

        $result = $driver->quote('Model.*');
        $expected = "'Model.*'";
        $this->assertEquals($expected, $result);

        $result = $driver->quote("O'hare");
        $expected = "'O\\'hare'";
        $this->assertEquals($expected, $result);

        $result = $driver->quote("O''hare");
        $expected = "'O\\'\\'hare'";
        $this->assertEquals($expected, $result);

        $result = $driver->quote("O\slash");
        $expected = "'O\\\\slash'";
        $this->assertEquals($expected, $result);
    }
}
