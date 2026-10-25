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
 * @since         5.5.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Database\Schema;

use Cake\Database\Driver;
use Cake\Database\Driver\Mariadb;
use Cake\Database\Enum\DriverFeature;
use Cake\Database\Schema\Collection as SchemaCollection;
use Cake\Database\Schema\ForeignKey;
use Cake\Database\Schema\MariadbSchemaDialect;
use Cake\Database\Schema\TableSchema;
use Cake\Database\Schema\UniqueKey;
use Cake\Database\StatementInterface;
use Cake\Datasource\ConnectionManager;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test case for Mariadb Schema Dialect.
 */
class MariadbSchemaDialectTest extends MysqlSchemaDialectTest
{
    protected string $schemaDialectClass = MariadbSchemaDialect::class;

    protected string $driverClass = Mariadb::class;

    /**
     * Provides default values to reflect.
     *
     * @return array<string, array{string, ?string, ?string}>
     */
    public static function columnDefaultProvider(): array
    {
        return [
            'null' => ['varchar(20)', null, null],
            'literal' => ['varchar(20)', 'example', 'example'],
            'timestamp' => ['timestamp', 'current_timestamp()', 'CURRENT_TIMESTAMP'],
            'text with collation' => ['text', "_utf8mb4\\'abc\\'", 'abc'],
        ];
    }

    /**
     * Tests default reflection with the MariaDB driver.
     *
     * @param string $type The database column type.
     * @param string|null $default The reflected database default.
     * @param string|null $expected The normalized default.
     */
    #[DataProvider('columnDefaultProvider')]
    public function testConvertColumnDefault(string $type, ?string $default, ?string $expected): void
    {
        $driver = Mockery::mock(Mariadb::class)->makePartial();
        $driver->shouldReceive('connect')->once();
        $driver->shouldReceive('quoteIdentifier')->andReturnUsing(fn($v) => "`{$v}`");

        $statement = Mockery::mock(StatementInterface::class);
        $statement->shouldReceive('fetchAll')
            ->with('assoc')
            ->andReturn([[
                'Field' => 'field',
                'Type' => $type,
                'Null' => 'YES',
                'Default' => $default,
                'Collation' => null,
                'Comment' => '',
                'Extra' => '',
            ]]);
        $driver->shouldReceive('execute')->andReturn($statement);

        $dialect = new MariadbSchemaDialect($driver);
        $columns = $dialect->describeColumns('articles');

        $this->assertSame($expected, $columns[0]['default']);
    }

    /**
     * Helper method for skipping tests that need a real connection.
     */
    protected function needsConnection(): void
    {
        $config = ConnectionManager::getConfig('test');
        $this->skipIf(!str_contains($config['driver'], 'Mariadb'), 'Not using Mariadb for test config');
    }

    /**
     * Test describing a table with Mariadb
     *
     * Overrides a test in MysqlSchemaDialectTest
     */
    public function testDescribeTable(): void
    {
        $connection = ConnectionManager::get('test');
        $this->createTables($connection);

        $dialect = $connection->getDriver()->schemaDialect();
        $result = $dialect->describe('schema_articles');
        $this->assertInstanceOf(TableSchema::class, $result);
        $expected = [
            'id' => [
                'type' => 'biginteger',
                'null' => false,
                'unsigned' => false,
                'default' => null,
                'length' => null,
                'precision' => null,
                'comment' => null,
                'autoIncrement' => true,
                'generated' => null,
            ],
            'title' => [
                'type' => 'string',
                'null' => true,
                'default' => null,
                'length' => 20,
                'precision' => null,
                'comment' => 'A title',
                'charset' => null,
                'collate' => 'utf8_general_ci',
            ],
            'body' => [
                'type' => 'text',
                'null' => true,
                'default' => null,
                'length' => null,
                'precision' => null,
                'comment' => null,
                'charset' => null,
                'collate' => 'utf8_general_ci',
            ],
            'author_id' => [
                'type' => 'integer',
                'null' => false,
                'unsigned' => false,
                'default' => null,
                'length' => null,
                'precision' => null,
                'comment' => null,
                'autoIncrement' => null,
                'generated' => null,
            ],
            'unique_id' => [
                'type' => 'integer',
                'null' => false,
                'unsigned' => false,
                'default' => null,
                'length' => null,
                'precision' => null,
                'comment' => null,
                'autoIncrement' => null,
                'generated' => null,
            ],
            'published' => [
                'type' => 'boolean',
                'null' => true,
                'default' => 0,
                'length' => null,
                'precision' => null,
                'comment' => null,
            ],
            'allow_comments' => [
                'type' => 'boolean',
                'null' => true,
                'default' => 0,
                'length' => null,
                'precision' => null,
                'comment' => null,
            ],
            'location' => [
                'type' => 'point',
                'null' => true,
                'default' => null,
                'length' => null,
                'precision' => null,
                'comment' => null,
                'srid' => null,
            ],
            'year_type' => [
                'type' => 'year',
                'null' => true,
                'default' => null,
                'length' => null,
                'precision' => null,
                'comment' => null,
            ],
            // MariaDb aliases JSON to LONGTEXT
            // https://mariadb.com/kb/en/json/
            'config' => [
                'type' => 'text',
                'null' => true,
                'default' => null,
                'length' => 4294967295,
                'precision' => null,
                'comment' => '',
                'charset' => null,
                'collate' => 'utf8mb4_bin',
            ],
            'created' => [
                'type' => 'datetime',
                'null' => true,
                'default' => null,
                'length' => null,
                'precision' => null,
                'comment' => null,
                'onUpdate' => null,
            ],
            'created_with_precision' => [
                'type' => 'datetimefractional',
                'null' => true,
                'default' => 'current_timestamp(3)',
                'length' => null,
                'precision' => 3,
                'comment' => '',
                'onUpdate' => null,
            ],
            'updated' => [
                'type' => 'datetime',
                'null' => true,
                'default' => 'CURRENT_TIMESTAMP',
                'length' => null,
                'precision' => null,
                'comment' => '',
                'onUpdate' => 'CURRENT_TIMESTAMP',
            ],
        ];

        $driver = ConnectionManager::get('test')->getDriver();
        // MariaDB 10.5+ uses utf8mb3 alias instead of utf8
        if (version_compare($driver->version(), '10.5.0', '>=')) {
            $expected['title']['collate'] = 'utf8mb3_general_ci';
            $expected['body']['collate'] = 'utf8mb3_general_ci';
        }

        $this->assertEquals(['id'], $result->getPrimaryKey());
        foreach ($expected as $field => $definition) {
            $this->assertEquals(
                $definition,
                $result->getColumn($field),
                'Field definition does not match for ' . $field,
            );

            // Integration test for column() method.
            $col = $result->column($field);
            $this->assertEquals($definition['type'], $col->getType());
            $this->assertEquals($definition['null'], $col->getNull());
            $this->assertEquals($definition['length'], $col->getLength());
            $this->assertEquals($definition['default'], $col->getDefault());
            $this->assertEquals($definition['precision'], $col->getPrecision());
            $this->assertEquals($definition['comment'], $col->getComment());
            if (isset($definition['onUpdate'])) {
                $this->assertEquals($definition['onUpdate'], $col->getOnUpdate());
            } else {
                $this->assertNull($col->getOnUpdate());
            }
            if (isset($definition['collate'])) {
                $this->assertEquals($definition['collate'], $col->getCollate());
            } else {
                $this->assertNull($col->getCollate());
            }
            if (isset($definition['autoIncrement'])) {
                $this->assertEquals($definition['autoIncrement'], $col->getIdentity());
            } else {
                $this->assertFalse($col->getIdentity());
            }
        }

        $columns = $dialect->describeColumns('schema_articles');
        foreach ($columns as $column) {
            $this->assertArrayHasKey($column['name'], $expected);
            $expectedItem = $expected[$column['name']];
            $expectedFields = array_intersect_key($expectedItem, $column);
            $resultFields = array_intersect_key($column, $expectedFields);
            $this->assertEquals($expectedFields, $resultFields);
        }
    }

    /**
     * Tests JSON column parsing on Mariadb which reflects as longtext
     */
    public function testDescribeJson(): void
    {
        $connection = ConnectionManager::get('test');
        $this->createTables($connection);
        $this->skipIf(!$connection->getDriver()->supports(DriverFeature::JSON), 'Does not support native json');

        $schema = new SchemaCollection($connection);
        $result = $schema->describe('schema_json');
        $this->assertInstanceOf(TableSchema::class, $result);
        $expected = [
            'type' => 'text',
            'null' => false,
            'default' => null,
            'length' => 4294967295,
            'precision' => null,
            'comment' => '',
            'charset' => null,
            'collate' => 'utf8mb4_bin',
        ];
        $this->assertEquals(
            $expected,
            $result->getColumn('data'),
            'Field definition does not match for data',
        );
    }

    /**
     * Test that schema reflection works for geosptial columns.
     */
    public function testDescribeTableGeometry(): void
    {
        $this->needsConnection();
        $connection = ConnectionManager::get('test');

        $table = <<<SQL
            CREATE TABLE schema_geometry (
                id INTEGER,
                geo_line LINESTRING,
                geo_geometry GEOMETRY,
                geo_point POINT REF_SYSTEM_ID=4326,
                geo_polygon POLYGON REF_SYSTEM_ID=3857 NOT NULL
            )
            SQL;
        $connection->execute($table);
        $schema = new SchemaCollection($connection);
        $result = $schema->describe('schema_geometry');
        $connection->execute('DROP TABLE schema_geometry');

        $expected = [
            'id' => [
                'type' => 'integer',
                'null' => true,
                'default' => null,
                'length' => null,
                'precision' => null,
                'unsigned' => false,
                'comment' => '',
                'autoIncrement' => null,
                'generated' => null,
            ],
            'geo_line' => [
                'type' => 'linestring',
                'null' => true,
                'default' => null,
                'precision' => null,
                'length' => null,
                'comment' => '',
                'srid' => null,
            ],
            'geo_geometry' => [
                'type' => 'geometry',
                'null' => true,
                'default' => null,
                'precision' => null,
                'length' => null,
                'comment' => '',
                'srid' => null,
            ],
            'geo_point' => [
                'type' => 'point',
                'null' => true,
                'default' => '',
                'precision' => null,
                'length' => null,
                'comment' => '',
                'srid' => 4326,
            ],
            'geo_polygon' => [
                'type' => 'polygon',
                'null' => false,
                'default' => null,
                'precision' => null,
                'length' => null,
                'comment' => '',
                'srid' => 3857,
            ],
        ];
        foreach ($expected as $field => $definition) {
            $this->assertSame(
                $definition['srid'] ?? null,
                $result->getColumn($field)['srid'] ?? null,
                "SRID mismatch in {$field} column",
            );
            $this->assertEquals($definition, $result->getColumn($field), "Mismatch in {$field} column");
        }
    }

    /**
     * Mariadb uses `REF_SYSTEM_ID` right after the type instead of a trailing `SRID`.
     *
     * Overrides a provider in MysqlSchemaDialectTest
     *
     * @return array<array{string, array<string, mixed>, string}>
     */
    public static function columnSqlProvider(): array
    {
        $cases = array_filter(
            parent::columnSqlProvider(),
            fn(array $case) => !str_contains($case[2], ' SRID '),
        );

        return array_merge($cases, [
            ['g', ['type' => 'geometry', 'null' => false, 'srid' => 4326], '`g` GEOMETRY REF_SYSTEM_ID=4326 NOT NULL'],
            ['p', ['type' => 'point', 'null' => false, 'srid' => 4326], '`p` POINT REF_SYSTEM_ID=4326 NOT NULL'],
            [
                'l',
                ['type' => 'linestring', 'null' => false, 'srid' => 4326],
                '`l` LINESTRING REF_SYSTEM_ID=4326 NOT NULL',
            ],
            ['p', ['type' => 'polygon', 'null' => false, 'srid' => 4326], '`p` POLYGON REF_SYSTEM_ID=4326 NOT NULL'],
        ]);
    }

    /**
     * Test describing a table with indexes in Mariadb
     *
     * Overrides a test in MysqlSchemaDialectTest
     */
    public function testDescribeTableIndexes(): void
    {
        $connection = ConnectionManager::get('test');
        $this->createTables($connection);

        $database = $connection->getDriver()->config()['database'];
        $dialect = $connection->getDriver()->schemaDialect();
        $result = $dialect->describe('schema_articles');
        $this->assertInstanceOf(TableSchema::class, $result);

        $expected = [
            'primary' => [
                'type' => 'primary',
                'columns' => ['id'],
            ],
            'length_idx' => [
                'type' => 'unique',
                'columns' => ['title'],
                'length' => [
                    'title' => 4,
                ],
            ],
            'author_idx_fk' => [
                'type' => 'foreign',
                'columns' => ['author_id'],
                'references' => ['schema_authors', 'id'],
                'update' => 'cascade',
                'delete' => 'restrict',
                'deferrable' => null,
            ],
            'unique_id_idx' => [
                'type' => 'unique',
                'columns' => [
                    'unique_id',
                ],
                'length' => [],
            ],
            'author_idx' => [
                'type' => 'index',
                'columns' => ['author_id'],
                'length' => [],
            ],
        ];

        $this->assertEquals($expected['primary'], $result->getConstraint('primary'));
        $primary = $result->constraint('primary');
        $this->assertEquals($expected['primary']['columns'], $primary->getColumns());
        $this->assertEquals('primary', $primary->getName());

        $this->assertEquals($expected['length_idx'], $result->getConstraint('length_idx'));
        $key = $result->constraint('length_idx');
        $this->assertEquals('length_idx', $key->getName());
        $this->assertEquals($expected['length_idx']['columns'], $key->getColumns());
        $this->assertEquals(['title' => 4], $key->getLength());

        $this->assertEquals($expected['author_idx_fk'], $result->getConstraint('author_idx'));
        $this->assertEquals($expected['unique_id_idx'], $result->getConstraint('unique_id_idx'));
        $key = $result->constraint('unique_id_idx');
        $this->assertEquals('unique_id_idx', $key->getName());
        $this->assertEquals($expected['unique_id_idx']['columns'], $key->getColumns());
        $this->assertSame([], $key->getLength(), 'length should be an empty array as it has been set.');

        $this->assertCount(1, $result->indexes());
        $this->assertEquals($expected['author_idx'], $result->getIndex('author_idx'));

        // Compare with describeIndexes() which includes indexes + uniques
        $indexes = $dialect->describeIndexes('schema_articles');
        $prefixed = $dialect->describeIndexes("{$database}.schema_articles");
        $this->assertEquals($indexes, $prefixed, 'prefixed tables should work');

        foreach ($indexes as $index) {
            $this->assertArrayHasKey($index['name'], $expected);
            $expectedItem = $expected[$index['name']];
            $expectedFields = array_intersect_key($expectedItem, $index);
            $resultFields = array_intersect_key($index, $expectedFields);

            $this->assertNotEmpty($resultFields);
            $this->assertEquals($expectedFields, $resultFields);

            // describeIndexes will return primary keys, and unique indexes which are
            if (in_array($index['type'], [TableSchema::INDEX_INDEX, TableSchema::INDEX_FULLTEXT], true)) {
                // Compare with the index() method as well.
                $indexObject = $result->index($index['name']);
            } else {
                // Compare with the constraint() method as well.
                $indexObject = $result->constraint($index['name']);
            }
            foreach ($expectedFields as $key => $value) {
                if ($key == 'length' && !method_exists($indexObject, 'getLength')) {
                    $this->assertEmpty($value, 'length should not be present in in this type');
                    continue;
                }
                $this->assertEquals($value, $indexObject->{'get' . ucfirst($key)}());
            }
        }

        // Compare describeForeignKeys()
        $keys = $dialect->describeForeignKeys('schema_articles');
        $prefixed = $dialect->describeForeignKeys("{$database}.schema_articles");
        $this->assertEquals($keys, $prefixed, 'prefixed tables should work');

        foreach ($keys as $foreignKey) {
            $name = $foreignKey['name'];
            if ($name === 'author_idx') {
                $name = 'author_idx_fk';
            }
            $this->assertArrayHasKey($name, $expected);
            $expectedItem = $expected[$name];
            $expectedFields = array_intersect_key($expectedItem, $foreignKey);
            $resultFields = array_intersect_key($foreignKey, $expectedFields);

            $this->assertNotEmpty($resultFields);
            $this->assertEquals($expectedFields, $resultFields);

            // Compare with the constraint() method as well.
            $indexObject = $result->constraint($foreignKey['name']);
            foreach ($expectedItem as $key => $value) {
                $this->assertInstanceOf(ForeignKey::class, $indexObject);
                if ($key == 'references') {
                    $this->assertEquals($value[0], $indexObject->getReferencedTable());
                    $this->assertEquals((array)$value[1], $indexObject->getReferencedColumns());
                    continue;
                }
                if ($key === 'length' && !$indexObject instanceof UniqueKey) {
                    $this->assertEquals([], $value);
                    continue;
                }
                $this->assertEquals($value, $indexObject->{'get' . ucfirst($key)}());
            }
        }
    }

    /**
     * Get a schema instance with a mocked driver/pdo instances
     */
    protected function getMockedDriver($version = '10.2.7'): Driver
    {
        $this->needsConnection();

        $this->pdo = Mockery::mock(PDOMocked::class);
        $this->pdo
            ->shouldReceive('quote')
            ->andReturnUsing(function ($value) {
                return "'{$value}'";
            });

        $driver = Mockery::mock(Mariadb::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $driver->__construct(['database' => 'cake', 'username' => 'root', 'password' => '']);

        $driver->shouldReceive('createPdo')
            ->andReturn($this->pdo);

        $driver->shouldReceive('version')
            ->andReturn($version);

        $driver->connect();

        return $driver;
    }
}
