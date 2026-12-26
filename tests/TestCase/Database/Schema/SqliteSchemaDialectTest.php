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
namespace Cake\Test\TestCase\Database\Schema;

use Cake\Database\Connection;
use Cake\Database\Driver;
use Cake\Database\Driver\Sqlite;
use Cake\Database\Expression\QueryExpression;
use Cake\Database\Schema\CheckConstraint;
use Cake\Database\Schema\Collection as SchemaCollection;
use Cake\Database\Schema\Constraint;
use Cake\Database\Schema\ForeignKey;
use Cake\Database\Schema\SqliteSchemaDialect;
use Cake\Database\Schema\TableSchema;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Mockery;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test case for Sqlite Schema Dialect.
 */
class SqliteSchemaDialectTest extends TestCase
{
    protected PDO $pdo;

    protected function tearDown(): void
    {
        parent::tearDown();

        /** @var \Cake\Database\Connection $connection */
        $connection = ConnectionManager::get('test');
        if ($connection->getDriver() instanceof Sqlite) {
            $connection->execute('DROP VIEW IF EXISTS view_schema_articles');
            $connection->execute('DROP TABLE IF EXISTS schema_articles');
            $connection->execute('DROP TABLE IF EXISTS schema_authors');
            $connection->execute('DROP TABLE IF EXISTS schema_no_rowid_pk');
            $connection->execute('DROP TABLE IF EXISTS schema_unique_constraint_variations');
            $connection->execute('DROP TABLE IF EXISTS schema_foreign_key_variations');
            $connection->execute('DROP TABLE IF EXISTS schema_composite');
        }
    }

    /**
     * Helper method for skipping tests that need a real connection.
     */
    protected function needsConnection(): void
    {
        $config = ConnectionManager::getConfig('test');
        $this->skipIf(!str_contains($config['driver'], 'Sqlite'), 'Not using Sqlite for test config');
    }

    /**
     * Creates tables for testing listTables/describe()
     *
     * @param \Cake\Database\Connection $connection
     */
    protected function createTables($connection): void
    {
        $this->needsConnection();

        $schema = new SchemaCollection($connection);
        $result = $schema->listTables();
        if (
            in_array('schema_articles', $result)
            && in_array('schema_authors', $result)
        ) {
            return;
        }

        $table = <<<SQL
            CREATE TABLE schema_authors (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name VARCHAR(50),
            bio TEXT,
            created DATETIME
            )
            SQL;
        $connection->execute($table);

        $table = <<<SQL
            CREATE TABLE schema_articles (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title VARCHAR(20) DEFAULT 'Let ''em eat cake',
            body TEXT,
            author_id INT(11) NOT NULL,
            unique_id UNSIGNED INTEGER NOT NULL,
            published BOOLEAN DEFAULT 0,
            reviewed BOOLEAN DEFAULT TRUE,
            created DATETIME,
            field1 VARCHAR(10) DEFAULT NULL,
            field2 VARCHAR(10) DEFAULT 'NULL',
            location POINT_TEXT,
            CONSTRAINT "title_idx" UNIQUE ("title", "body")
            CONSTRAINT "author_fk" FOREIGN KEY ("author_id") REFERENCES "schema_authors" ("id") ON UPDATE CASCADE ON DELETE RESTRICT
            CONSTRAINT "author_value_chk" CHECK (author_id > 0)
            );
            SQL;
        $connection->execute($table);
        $connection->execute('CREATE INDEX "created_idx" ON "schema_articles" ("created")');
        $connection->execute('CREATE UNIQUE INDEX "unique_id_idx" ON "schema_articles" ("unique_id")');

        $table = <<<SQL
            CREATE TABLE schema_no_rowid_pk (
            id INT PRIMARY KEY
            );
            SQL;
        $connection->execute($table);

        $table = <<<SQL
            CREATE TABLE schema_unique_constraint_variations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            no_quotes INTEGER,
            'single_''quotes' INTEGER,
            "double_""quotes" INTEGER,
            `tick_``quotes` INTEGER,
            [bracket_[quotes] INTEGER,
            foo INTEGER,
            bar INTEGER,
            baz INTEGER,
            zap INTEGER,
            CONSTRAINT no_quotes_idx UNIQUE (no_quotes)
            CONSTRAINT duplicate_idx UNIQUE (no_quotes)
            CONSTRAINT 'single_''quotes_idx' UNIQUE ('single_''quotes')
            CONSTRAINT "double_""quotes_idx" UNIQUE ("double_""quotes")
            CONSTRAINT `tick_``quotes_idx` UNIQUE (`tick_``quotes`)
            CONSTRAINT [bracket_[quotes_idx] UNIQUE ([bracket_[quotes])
            CONSTraint
                a_cat_walked_over_my_keyboard_idx     UNIque
                    (    id  ,'foo',
                        \t    "bar",     `baz`,
                [zap])
            );
            SQL;
        $connection->execute($table);

        $table = <<<SQL
            CREATE TABLE schema_foreign_key_variations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            author_id INT(11),
            author_name VARCHAR(50),
            CONSTRAINT author_fk FOREIGN KEY (author_id) REFERENCES schema_authors (id) ON UPDATE CASCADE ON DELETE RESTRICT
            CONSTRAINT multi_col_author_fk FOREIGN KEY (author_id, author_name) REFERENCES schema_authors (id, name) ON UPDATE CASCADE
            );
            SQL;
        $connection->execute($table);

        $sql = <<<SQL
            CREATE TABLE schema_composite (
                "id" INTEGER NOT NULL,
                "site_id" INTEGER NOT NULL,
                "name" VARCHAR(255),
                PRIMARY KEY("id", "site_id")
            );
            SQL;

        $connection->execute($sql);

        $view = <<<SQL
            CREATE VIEW view_schema_articles AS
                SELECT count(*) as total FROM schema_articles
            SQL;

        $connection->execute($view);
    }

    /**
     * Data provider for convert column testing
     */
    public static function convertColumnProvider(): array
    {
        return [
            [
                'DATETIME',
                ['type' => 'datetime', 'length' => null],
            ],
            [
                'DATE',
                ['type' => 'date', 'length' => null],
            ],
            [
                'TIME',
                ['type' => 'time', 'length' => null],
            ],
            [
                'BOOLEAN DEFAULT 0',
                ['type' => 'boolean', 'length' => null, 'default' => 0],
            ],
            [
                'BIGINT',
                ['type' => 'biginteger', 'length' => null, 'unsigned' => false],
            ],
            [
                'UNSIGNED BIGINT',
                ['type' => 'biginteger', 'length' => null, 'unsigned' => true],
            ],
            [
                'VARCHAR(255)',
                ['type' => 'string', 'length' => 255],
            ],
            [
                'CHAR(25)',
                ['type' => 'char', 'length' => 25],
            ],
            [
                'CHAR(36)',
                ['type' => 'uuid', 'length' => null],
            ],
            [
                'BINARY(16)',
                ['type' => 'binaryuuid', 'length' => null],
            ],
            [
                'BINARY(1)',
                ['type' => 'binary', 'length' => 1],
            ],
            [
                'BLOB',
                ['type' => 'binary', 'length' => null],
            ],
            [
                'INTEGER(11)',
                ['type' => 'integer', 'length' => 11, 'unsigned' => false],
            ],
            [
                'UNSIGNED INTEGER(11)',
                ['type' => 'integer', 'length' => 11, 'unsigned' => true],
            ],
            [
                'TINYINT(3)',
                ['type' => 'tinyinteger', 'length' => 3, 'unsigned' => false],
            ],
            [
                'UNSIGNED TINYINT(3)',
                ['type' => 'tinyinteger', 'length' => 3, 'unsigned' => true],
            ],
            [
                'SMALLINT(5)',
                ['type' => 'smallinteger', 'length' => 5, 'unsigned' => false],
            ],
            [
                'UNSIGNED SMALLINT(5)',
                ['type' => 'smallinteger', 'length' => 5, 'unsigned' => true],
            ],
            [
                'MEDIUMINT(10)',
                ['type' => 'integer', 'length' => 10, 'unsigned' => false],
            ],
            [
                'FLOAT',
                ['type' => 'float', 'length' => null, 'precision' => null, 'unsigned' => false],
            ],
            [
                'DOUBLE',
                ['type' => 'float', 'length' => null, 'precision' => null, 'unsigned' => false],
            ],
            [
                'UNSIGNED DOUBLE',
                ['type' => 'float', 'length' => null, 'precision' => null, 'unsigned' => true],
            ],
            [
                'REAL',
                ['type' => 'float', 'length' => null, 'precision' => null, 'unsigned' => false],
            ],
            [
                'DECIMAL(11,2)',
                ['type' => 'decimal', 'length' => 11, 'precision' => 2, 'unsigned' => false],
            ],
            [
                'UNSIGNED DECIMAL(11,2)',
                ['type' => 'decimal', 'length' => 11, 'precision' => 2, 'unsigned' => true],
            ],
            [
                'UUID_TEXT',
                ['type' => 'uuid', 'length' => null],
            ],
            [
                'UUID_BLOB',
                ['type' => 'binaryuuid', 'length' => null],
            ],
            [
                'GEOMETRY_TEXT',
                ['type' => 'geometry', 'length' => null],
            ],
            [
                'POINT_TEXT',
                ['type' => 'point', 'length' => null],
            ],
            [
                'LINESTRING_TEXT',
                ['type' => 'linestring', 'length' => null],
            ],
            [
                'POLYGON_TEXT',
                ['type' => 'polygon', 'length' => null],
            ],
        ];
    }

    /**
     * Test parsing SQLite column types from field description.
     */
    #[DataProvider('convertColumnProvider')]
    public function testConvertColumn(string $type, array $expected): void
    {
        $this->needsConnection();
        /** @var \Cake\Database\Connection $connection */
        $connection = ConnectionManager::get('test');
        $sql = <<<SQL
            CREATE TABLE convert_columns (
                reflection {$type}
            );
            SQL;
        $connection->execute($sql);

        $driver = $connection->getDriver();
        $dialect = $driver->schemaDialect();
        $table = $dialect->describe('convert_columns');
        $connection->execute('DROP TABLE convert_columns');

        $data = $table->column('reflection')->toArray();
        $this->assertArrayIsEqualToArrayOnlyConsideringListOfKeys(
            $expected,
            $data,
            array_keys($expected),
        );
    }

    /**
     * Test SchemaCollection listing tables with Sqlite
     */
    public function testListTables(): void
    {
        $connection = ConnectionManager::get('test');
        $this->createTables($connection);
        $schema = new SchemaCollection($connection);

        $result = $schema->listTables();
        $this->assertIsArray($result);
        $this->assertContains('schema_articles', $result);
        $this->assertContains('schema_authors', $result);
        $this->assertContains('view_schema_articles', $result);

        $resultNoViews = $schema->listTablesWithoutViews();
        $this->assertIsArray($resultNoViews);
        $this->assertContains('schema_authors', $resultNoViews);
        $this->assertContains('schema_articles', $resultNoViews);
        $this->assertNotContains('view_schema_articles', $resultNoViews);
    }

    /**
     * Test describing a table with Sqlite
     */
    public function testDescribeTable(): void
    {
        $connection = ConnectionManager::get('test');
        $this->createTables($connection);

        $schema = new SchemaCollection($connection);
        $result = $schema->describe('schema_articles');
        $expected = [
            'id' => [
                'type' => 'integer',
                'null' => false,
                'default' => null,
                'length' => null,
                'precision' => null,
                'comment' => null,
                'unsigned' => false,
                'autoIncrement' => true,
                'generated' => null,
            ],
            'title' => [
                'type' => 'string',
                'null' => true,
                'default' => "Let 'em eat cake",
                'length' => 20,
                'precision' => null,
                'comment' => null,
                'charset' => null,
                'collate' => null,
            ],
            'body' => [
                'type' => 'text',
                'null' => true,
                'default' => null,
                'length' => null,
                'precision' => null,
                'comment' => null,
                'charset' => null,
                'collate' => null,
            ],
            'author_id' => [
                'type' => 'integer',
                'null' => false,
                'default' => null,
                'length' => 11,
                'unsigned' => false,
                'precision' => null,
                'comment' => null,
                'autoIncrement' => false,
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
            'reviewed' => [
                'type' => 'boolean',
                'null' => true,
                'default' => 1,
                'length' => null,
                'precision' => null,
                'comment' => null,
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
            'field1' => [
                'type' => 'string',
                'null' => true,
                'default' => null,
                'length' => 10,
                'precision' => null,
                'comment' => null,
                'charset' => null,
                'collate' => null,
            ],
            'field2' => [
                'type' => 'string',
                'null' => true,
                'default' => 'NULL',
                'length' => 10,
                'precision' => null,
                'comment' => null,
                'charset' => null,
                'collate' => null,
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
        ];
        $this->assertInstanceOf(TableSchema::class, $result);
        $this->assertEquals(['id'], $result->getPrimaryKey());
        foreach ($expected as $field => $definition) {
            $testColumn = $result->getColumn($field);
            $this->assertNotEmpty($testColumn);
            ksort($testColumn);
            ksort($definition);
            $this->assertSame($definition, $testColumn, "Difference in {$field}");
        }
    }

    public function testDescribeTableQuotedDefaults(): void
    {
        $this->needsConnection();
        $connection = ConnectionManager::get('test');
        $connection->execute(
            "CREATE TABLE quoted_defaults (id INTEGER PRIMARY KEY, active BOOLEAN DEFAULT '1', "
                . "confirmed BOOLEAN DEFAULT 'true', archived BOOLEAN DEFAULT '0', "
                . "notes TEXT DEFAULT 'first line\nsecond line')",
        );

        $schema = new SchemaCollection($connection);
        $result = $schema->describe('quoted_defaults');
        $connection->execute('DROP TABLE quoted_defaults');

        $this->assertSame(1, $result->getColumn('active')['default']);
        $this->assertSame(1, $result->getColumn('confirmed')['default']);
        $this->assertSame(0, $result->getColumn('archived')['default']);
        $this->assertSame("first line\nsecond line", $result->getColumn('notes')['default']);
    }

    /**
     * Tests SQLite views
     */
    public function testDescribeView(): void
    {
        $connection = ConnectionManager::get('test');
        $this->createTables($connection);

        $schema = new SchemaCollection($connection);
        $result = $schema->describe('view_schema_articles');
        $expected = [
            'total' => [
                'type' => 'text',
                'length' => null,
                'null' => true,
                'default' => null,
                'charset' => null,
                'collate' => null,
                'precision' => null,
                'comment' => null,
            ],
        ];
        $this->assertInstanceOf(TableSchema::class, $result);
        foreach ($expected as $field => $definition) {
            $this->assertSame($definition, $result->getColumn($field));
        }
    }

    /**
     * Test describing a table with Sqlite and composite keys
     *
     * Composite keys in SQLite are never autoincrement, and shouldn't be marked
     * as such.
     */
    public function testDescribeTableCompositeKey(): void
    {
        $connection = ConnectionManager::get('test');
        $this->createTables($connection);
        $schema = new SchemaCollection($connection);
        $result = $schema->describe('schema_composite');

        $this->assertEquals(['id', 'site_id'], $result->getPrimaryKey());
        $this->assertFalse($result->getColumn('site_id')['autoIncrement'], 'site_id should not be autoincrement');
        $this->assertFalse($result->getColumn('id')['autoIncrement'], 'id should not be autoincrement');
    }

    /**
     * Test describing a table with indexes
     */
    public function testDescribeTableIndexes(): void
    {
        $connection = ConnectionManager::get('test');
        $this->createTables($connection);

        $dialect = $connection->getDriver()->schemaDialect();
        $result = $dialect->describe('schema_articles');

        // Includes unique and primary keys.
        $indexes = $dialect->describeIndexes('schema_articles');
        $this->assertCount(4, $indexes);

        // Compare with the index() API.
        foreach ($indexes as $index) {
            if ($index['type'] !== TableSchema::INDEX_INDEX) {
                continue;
            }
            $indexObj = $result->index($index['name']);
            foreach ($index as $key => $value) {
                $this->assertEquals($value, $indexObj->{'get' . ucfirst($key)}());
            }
        }

        $foreignKeys = $dialect->describeForeignKeys('schema_articles');
        $this->assertCount(1, $foreignKeys);

        $this->assertInstanceOf(TableSchema::class, $result);
        $expected = [
            'primary' => [
                'type' => 'primary',
                'columns' => ['id'],
            ],
            'title_idx' => [
                'type' => 'unique',
                'columns' => ['title', 'body'],
                'length' => [],
            ],
            'author_fk' => [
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
            'author_value_chk' => [
                'type' => 'check',
                'expression' => 'author_id > 0',
            ],
        ];
        $this->assertCount(5, $result->constraints());
        $this->assertEquals($expected['primary'], $result->getConstraint('primary'));

        $primary = $result->constraint('primary');
        $this->assertInstanceOf(Constraint::class, $primary);
        $this->assertSame('primary', $primary->getName());
        $this->assertSame($expected['primary']['columns'], $primary->getColumns());

        $check = $result->constraint('author_value_chk');
        $this->assertInstanceOf(CheckConstraint::class, $check);
        $this->assertSame('author_value_chk', $check->getName());
        $this->assertSame($expected['author_value_chk']['expression'], $check->getExpression());

        $this->assertEquals(
            $expected['author_fk'],
            $result->getConstraint('author_fk'),
        );
        $expectedAuthorIdFk = $expected['author_fk'];
        $expectedAuthorIdFk['name'] = 'author_fk';
        $expectedAuthorIdFk['length'] = [];
        $this->assertEquals($expectedAuthorIdFk, $foreignKeys[0]);

        $foreignKey = $result->constraint('author_fk');
        $this->assertInstanceOf(ForeignKey::class, $foreignKey);
        $this->assertSame('author_fk', $foreignKey->getName());
        $this->assertSame($foreignKeys[0]['columns'], $foreignKey->getColumns());
        $this->assertSame($foreignKeys[0]['references'][0], $foreignKey->getReferencedTable());
        $this->assertSame((array)$foreignKeys[0]['references'][1], $foreignKey->getReferencedColumns());
        $this->assertSame($foreignKeys[0]['update'], $foreignKey->getUpdate());
        $this->assertSame($foreignKeys[0]['delete'], $foreignKey->getDelete());

        $this->assertEquals(
            $expected['title_idx'],
            $result->getConstraint('title_idx'),
        );
        $this->assertEquals($expected['unique_id_idx'], $result->getConstraint('unique_id_idx'));

        // Compare with describeIndexes() & constraint() result
        $this->assertEquals($expected['unique_id_idx'] + ['name' => 'unique_id_idx'], $indexes[0]);
        $unique = $result->constraint('unique_id_idx');
        $this->assertInstanceOf(Constraint::class, $unique);
        $this->assertSame(Constraint::UNIQUE, $unique->getType());
        $this->assertSame('unique_id_idx', $unique->getName());
        $this->assertSame($expected['unique_id_idx']['columns'], $unique->getColumns());

        $this->assertCount(1, $result->indexes());
        $expected = [
            'type' => 'index',
            'columns' => ['created'],
            'length' => [],
        ];
        $this->assertEquals($expected, $result->getIndex('created_idx'));

        // Compare with describeIndexes result
        $expected['name'] = 'created_idx';
        $this->assertEquals($expected, $indexes[1]);

        $schema = new SchemaCollection($connection);
        $result = $schema->describe('schema_no_rowid_pk');
        $this->assertInstanceOf(TableSchema::class, $result);

        $this->assertSame(['sqlite_autoindex_schema_no_rowid_pk_1'], $result->constraints());

        $schema = new SchemaCollection($connection);
        $result = $schema->describe('schema_unique_constraint_variations');
        $this->assertInstanceOf(TableSchema::class, $result);

        $expected = [
            'primary' => [
                'type' => 'primary',
                'columns' => [
                    'id',
                ],
                'length' => [],
            ],
            'a_cat_walked_over_my_keyboard_idx' => [
                'type' => 'unique',
                'columns' => [
                    'id',
                    'foo',
                    'bar',
                    'baz',
                    'zap',
                ],
                'length' => [],
            ],
            'bracket_[quotes_idx' => [
                'type' => 'unique',
                'columns' => [
                    'bracket_[quotes',
                ],
                'length' => [],
            ],
            'tick_`quotes_idx' => [
                'type' => 'unique',
                'columns' => [
                    'tick_`quotes',
                ],
                'length' => [],
            ],
            'double_"quotes_idx' => [
                'type' => 'unique',
                'columns' => [
                    'double_"quotes',
                ],
                'length' => [],
            ],
            "single_'quotes_idx" => [
                'type' => 'unique',
                'columns' => [
                    "single_'quotes",
                ],
                'length' => [],
            ],
            'no_quotes_idx' => [
                'type' => 'unique',
                'columns' => [
                    'no_quotes',
                ],
                'length' => [],
            ],
        ];
        $this->assertCount(7, $result->constraints());
        foreach ($expected as $name => $attrs) {
            $constraint = $result->constraint($name);
            $this->assertSame($name, $constraint->getName());
            $this->assertSame($attrs['columns'], $constraint->getColumns());
        }

        // Because all our 'constraints' are unique indexes
        // they are treated as indexes by the basic reflection API
        $indexes = $dialect->describeIndexes('schema_unique_constraint_variations');
        $this->assertCount(7, $indexes);
        foreach ($indexes as $index) {
            $name = $index['name'];
            $expectedIndex = $expected[$name];

            // Add the name to the expected data.
            $expectedIndex['name'] = $name;

            $this->assertNotEmpty($expectedIndex, 'Could not find expected for ' . $name);
            $this->assertEquals($expectedIndex, $index);
        }

        // No indexes in the TableSchema API
        $this->assertEmpty($result->indexes());
    }

    public function testDescribeIndexesTextPrimaryKey(): void
    {
        $this->needsConnection();
        $connection = ConnectionManager::get('test');
        $dialect = $connection->getDriver()->schemaDialect();

        $connection->execute('create table if not exists t(a text primary key)');
        $indexes = $dialect->describeIndexes('t');
        $table = $dialect->describe('t');
        $connection->execute('drop table t');

        $this->assertCount(1, $indexes);
        $primary = $indexes[0];
        $this->assertEquals('sqlite_autoindex_t_1', $primary['name']);
        $this->assertEquals(TableSchema::CONSTRAINT_PRIMARY, $primary['type']);
        $this->assertEquals(['a'], $primary['columns']);

        $primary = $table->constraint('sqlite_autoindex_t_1');
        $this->assertEquals('sqlite_autoindex_t_1', $primary->getName());
        $this->assertEquals(TableSchema::CONSTRAINT_PRIMARY, $primary->getType());
        $this->assertEquals(['a'], $primary->getColumns());
    }

    /**
     * Test describing a table with foreign keys
     */
    public function testDescribeTableForeignKeys(): void
    {
        $connection = ConnectionManager::get('test');
        $this->createTables($connection);

        /** @var \Cake\Database\Schema\SqliteSchemaDialect  $dialect */
        $dialect = $connection->getDriver()->schemaDialect();
        $result = $dialect->describe('schema_foreign_key_variations');
        $this->assertInstanceOf(TableSchema::class, $result);

        $expected = [
            'primary' => [
                'type' => 'primary',
                'columns' => ['id'],
            ],
            'multi_col_author_fk' => [
                'type' => 'foreign',
                'columns' => [
                    'author_id',
                    'author_name',
                ],
                'delete' => 'noAction',
                'update' => 'cascade',
                'deferrable' => null,
                'references' => [
                    'schema_authors',
                    ['id', 'name'],
                ],
            ],
            'author_fk' => [
                'type' => 'foreign',
                'columns' => [
                    'author_id',
                ],
                'delete' => 'restrict',
                'update' => 'cascade',
                'deferrable' => null,
                'references' => [
                    'schema_authors',
                    'id',
                ],
            ],
        ];
        foreach ($expected as $name => $constraint) {
            $this->assertSame($constraint, $result->getConstraint($name), "does not match {$name} constraint");
        }
        $this->assertCount(3, $result->constraints());

        $foreignKeys = $dialect->describeForeignKeys('schema_foreign_key_variations');
        $this->assertCount(2, $foreignKeys);
        foreach ($foreignKeys as $foreignKey) {
            $expectedForeignKey = $expected[$foreignKey['name']];
            $expectedForeignKey['name'] = $foreignKey['name'];
            $expectedForeignKey['length'] = [];
            $this->assertEquals($expectedForeignKey, $foreignKey);

            $key = $result->constraint($foreignKey['name']);
            $this->assertInstanceOf(ForeignKey::class, $key);
            $this->assertSame($expectedForeignKey['name'], $key->getName());
            $this->assertSame($expectedForeignKey['columns'], $key->getColumns());
            $this->assertSame($expectedForeignKey['references'][0], $key->getReferencedTable());
            $this->assertSame((array)$expectedForeignKey['references'][1], $key->getReferencedColumns());
            $this->assertSame($expectedForeignKey['update'], $key->getUpdate());
            $this->assertSame($expectedForeignKey['delete'], $key->getDelete());
        }
    }

    public function testDescribeForeignKeyActions(): void
    {
        $this->needsConnection();
        $connection = ConnectionManager::get('test');
        $connection->execute('CREATE TABLE fk_parents (id INTEGER PRIMARY KEY)');
        $connection->execute(
            'CREATE TABLE fk_children (id INTEGER PRIMARY KEY, '
                . 'parent_id INTEGER DEFAULT 1 REFERENCES fk_parents (id) ON UPDATE SET NULL ON DELETE SET DEFAULT)',
        );

        $schema = new SchemaCollection($connection);
        $result = $schema->describe('fk_children');
        $connection->execute('DROP TABLE fk_children');
        $connection->execute('DROP TABLE fk_parents');

        $key = $result->constraint('parent_id_0_fk');
        $this->assertInstanceOf(ForeignKey::class, $key);
        $this->assertSame(ForeignKey::SET_NULL, $key->getUpdate());
        $this->assertSame(ForeignKey::SET_DEFAULT, $key->getDelete());
    }

    public function testDescribeColumns(): void
    {
        $connection = ConnectionManager::get('test');
        $this->createTables($connection);
        /** @var \Cake\Database\Schema\SqliteSchemaDialect  $dialect */
        $dialect = $connection->getDriver()->schemaDialect();

        $result = $dialect->describeColumns('schema_articles');
        $expected = [
            [
                'name' => 'id',
                'type' => 'integer',
                'null' => false,
                'default' => null,
                'length' => null,
                'comment' => null,
                'unsigned' => false,
                'autoIncrement' => true,
            ],
            [
                'name' => 'title',
                'type' => 'string',
                'null' => true,
                'default' => "Let 'em eat cake",
                'length' => 20,
                'comment' => null,
            ],
            [
                'name' => 'body',
                'type' => 'text',
                'null' => true,
                'default' => null,
                'length' => null,
                'comment' => null,
            ],
            [
                'name' => 'author_id',
                'type' => 'integer',
                'null' => false,
                'default' => null,
                'length' => 11,
                'unsigned' => false,
                'comment' => null,
            ],
            [
                'name' => 'unique_id',
                'type' => 'integer',
                'null' => false,
                'default' => null,
                'length' => null,
                'unsigned' => true,
                'comment' => null,
            ],
            [
                'name' => 'published',
                'type' => 'boolean',
                'null' => true,
                'default' => 0,
                'length' => null,
                'comment' => null,
            ],
            [
                'name' => 'reviewed',
                'type' => 'boolean',
                'null' => true,
                'default' => true,
                'length' => null,
                'comment' => null,
            ],
            [
                'name' => 'created',
                'type' => 'datetime',
                'null' => true,
                'default' => null,
                'length' => null,
                'comment' => null,
            ],
            [
                'name' => 'field1',
                'type' => 'string',
                'null' => true,
                'default' => null,
                'length' => 10,
                'comment' => null,
            ],
            [
                'name' => 'field2',
                'type' => 'string',
                'null' => true,
                'default' => 'NULL',
                'length' => 10,
                'comment' => null,
            ],
            [
                'name' => 'location',
                'type' => 'point',
                'null' => true,
                'default' => null,
                'length' => null,
                'comment' => null,
            ],
        ];
        $this->assertEquals($expected, $result);

        // Test overlap with TableSchema
        $schema = $dialect->describe('schema_articles');
        foreach ($expected as $field) {
            $schemaField = $schema->getColumn($field['name']);
            $schemaAttrs = array_intersect_key($schemaField, $field);
            $expectedAttrs = array_intersect_key($field, $schemaAttrs);
            $this->assertEquals($expectedAttrs, $schemaAttrs);

            // Integration test for column() method.
            $col = $schema->column($field['name']);
            $this->assertEquals($field['type'], $col->getType());
            $this->assertEquals($field['null'], $col->getNull());
            $this->assertEquals($field['length'], $col->getLength());
            $this->assertEquals($field['default'], $col->getDefault());
            $this->assertEquals($field['comment'], $col->getComment());
            if (isset($field['autoIncrement'])) {
                $this->assertEquals($field['autoIncrement'], $col->getIdentity());
            } else {
                $this->assertFalse($col->getIdentity());
            }
        }
    }

    public function testDescribeTableCheckConstraints(): void
    {
        $connection = ConnectionManager::get('test');
        $this->createTables($connection);

        $schema = new SchemaCollection($connection);
        $result = $schema->describe('schema_articles');

        $constraint = $result->getConstraint('author_value_chk');
        $this->assertSame('author_id > 0', $constraint['expression']);

        $constraint = $result->constraint('author_value_chk');
        $this->assertInstanceOf(CheckConstraint::class, $constraint);
        $this->assertSame('author_value_chk', $constraint->getName());
        $this->assertSame('author_id > 0', $constraint->getExpression());
    }

    /**
     * Column provider for creating column sql
     */
    public static function columnSqlProvider(): array
    {
        return [
            // Unknown column type is preserved.
            [
                'title',
                ['type' => 'foobar', 'length' => 25, 'null' => true, 'default' => null],
                '"title" FOOBAR(25)',
            ],
            // strings
            [
                'title',
                ['type' => 'string', 'length' => 25, 'null' => false],
                '"title" VARCHAR(25) NOT NULL',
            ],
            [
                'title',
                ['type' => 'string', 'length' => 25, 'null' => true, 'default' => 'ignored'],
                '"title" VARCHAR(25) DEFAULT "ignored"',
            ],
            [
                'id',
                ['type' => 'string', 'length' => 32, 'null' => false],
                '"id" VARCHAR(32) NOT NULL',
            ],
            [
                'role',
                ['type' => 'string', 'length' => 10, 'null' => false, 'default' => 'admin'],
                '"role" VARCHAR(10) NOT NULL DEFAULT "admin"',
            ],
            [
                'title',
                ['type' => 'string'],
                '"title" VARCHAR',
            ],
            [
                'id',
                ['type' => 'uuid'],
                '"id" CHAR(36)',
            ],
            [
                'id',
                ['type' => 'binaryuuid'],
                '"id" BINARY(16)',
            ],
            // Text
            [
                'body',
                ['type' => 'text', 'null' => false, 'comment' => 'a comment'],
                '"body" TEXT NOT NULL /* a comment */',
            ],
            [
                'body',
                ['type' => 'text', 'length' => TableSchema::LENGTH_TINY, 'null' => false],
                '"body" VARCHAR(' . TableSchema::LENGTH_TINY . ') NOT NULL',
            ],
            [
                'body',
                ['type' => 'text', 'length' => TableSchema::LENGTH_MEDIUM, 'null' => false],
                '"body" TEXT NOT NULL',
            ],
            [
                'body',
                ['type' => 'text', 'length' => TableSchema::LENGTH_LONG, 'null' => false],
                '"body" TEXT NOT NULL',
            ],
            // Integers
            [
                'post_id',
                ['type' => 'smallinteger', 'length' => 5, 'unsigned' => false],
                '"post_id" SMALLINT(5)',
            ],
            [
                'post_id',
                ['type' => 'smallinteger', 'length' => 5, 'unsigned' => true],
                '"post_id" UNSIGNED SMALLINT(5)',
            ],
            [
                'post_id',
                ['type' => 'tinyinteger', 'length' => 3, 'unsigned' => false],
                '"post_id" TINYINT(3)',
            ],
            [
                'post_id',
                ['type' => 'tinyinteger', 'length' => 3, 'unsigned' => true],
                '"post_id" UNSIGNED TINYINT(3)',
            ],
            [
                'post_id',
                ['type' => 'integer', 'length' => 11, 'unsigned' => false],
                '"post_id" INTEGER(11)',
            ],
            [
                'post_id',
                ['type' => 'integer', 'length' => 11, 'unsigned' => true],
                '"post_id" UNSIGNED INTEGER(11)',
            ],
            [
                'post_id',
                ['type' => 'biginteger', 'length' => 20, 'unsigned' => false],
                '"post_id" BIGINT',
            ],
            [
                'post_id',
                ['type' => 'biginteger', 'length' => 20, 'unsigned' => true],
                '"post_id" UNSIGNED BIGINT',
            ],
            // Decimal
            [
                'value',
                ['type' => 'decimal', 'unsigned' => false],
                '"value" DECIMAL',
            ],
            [
                'value',
                ['type' => 'decimal', 'length' => 11, 'unsigned' => false],
                '"value" DECIMAL(11,0)',
            ],
            [
                'value',
                ['type' => 'decimal', 'length' => 11, 'unsigned' => true],
                '"value" UNSIGNED DECIMAL(11,0)',
            ],
            [
                'value',
                ['type' => 'decimal', 'length' => 12, 'precision' => 5, 'unsigned' => false],
                '"value" DECIMAL(12,5)',
            ],
            // Float
            [
                'value',
                ['type' => 'float'],
                '"value" FLOAT',
            ],
            [
                'value',
                ['type' => 'float', 'length' => 11, 'precision' => 3, 'unsigned' => false],
                '"value" FLOAT(11,3)',
            ],
            [
                'value',
                ['type' => 'float', 'length' => 11, 'precision' => 3, 'unsigned' => true],
                '"value" UNSIGNED FLOAT(11,3)',
            ],
            // Boolean
            [
                'checked',
                ['type' => 'boolean', 'null' => true, 'default' => false],
                '"checked" BOOLEAN DEFAULT FALSE',
            ],
            [
                'checked',
                ['type' => 'boolean', 'default' => true, 'null' => false],
                '"checked" BOOLEAN NOT NULL DEFAULT TRUE',
            ],
            // datetimes
            [
                'created',
                ['type' => 'datetime'],
                '"created" DATETIME',
            ],
            [
                'open_date',
                ['type' => 'datetime', 'null' => false, 'default' => '2016-12-07 23:04:00'],
                '"open_date" DATETIME NOT NULL DEFAULT "2016-12-07 23:04:00"',
            ],
            [
                'created',
                ['type' => 'datetime', 'default' => new QueryExpression('CURRENT_TIMESTAMP')],
                '"created" DATETIME DEFAULT CURRENT_TIMESTAMP',
            ],
            [
                'created',
                ['type' => 'datetime', 'default' => new QueryExpression('now()')],
                '"created" DATETIME DEFAULT now()',
            ],
            // Date & Time
            [
                'start_date',
                ['type' => 'date'],
                '"start_date" DATE',
            ],
            [
                'start_time',
                ['type' => 'time'],
                '"start_time" TIME',
            ],
            // timestamps
            [
                'created',
                ['type' => 'timestamp', 'null' => true],
                '"created" TIMESTAMP DEFAULT NULL',
            ],
            // Geospatial types
            [
                'g',
                ['type' => 'geometry'],
                '"g" GEOMETRY_TEXT',
            ],
            [
                'g',
                ['type' => 'geometry', 'null' => false, 'srid' => 4326],
                '"g" GEOMETRY_TEXT NOT NULL',
            ],
            [
                'p',
                ['type' => 'point'],
                '"p" POINT_TEXT',
            ],
            [
                'p',
                ['type' => 'point', 'null' => false, 'srid' => 4326],
                '"p" POINT_TEXT NOT NULL',
            ],
            [
                'l',
                ['type' => 'linestring'],
                '"l" LINESTRING_TEXT',
            ],
            [
                'l',
                ['type' => 'linestring', 'null' => false, 'srid' => 4326],
                '"l" LINESTRING_TEXT NOT NULL',
            ],
            [
                'p',
                ['type' => 'polygon'],
                '"p" POLYGON_TEXT',
            ],
            [
                'p',
                ['type' => 'polygon', 'null' => false, 'srid' => 4326],
                '"p" POLYGON_TEXT NOT NULL',
            ],
            [
                'start_date',
                ['type' => 'date', 'null' => false, 'default' => 'CURRENT_DATE'],
                '"start_date" DATE NOT NULL DEFAULT CURRENT_DATE',
            ],
            [
                'start_time',
                ['type' => 'time', 'null' => false, 'default' => 'current_time'],
                '"start_time" TIME NOT NULL DEFAULT CURRENT_TIME',
            ],
        ];
    }

    /**
     * Test the addConstraintSql method.
     */
    public function testAddConstraintSql(): void
    {
        $driver = $this->getMockedDriver();
        $connection = Mockery::mock(Connection::class)->makePartial();
        $connection->shouldReceive('getWriteDriver')
            ->andReturn($driver);

        $table = new TableSchema('posts');

        $result = $table->addConstraintSql($connection);
        $this->assertEmpty($result);
    }

    /**
     * Test the dropConstraintSql method.
     */
    public function testDropConstraintSql(): void
    {
        $driver = $this->getMockedDriver();
        $connection = Mockery::mock(Connection::class)->makePartial();
        $connection->shouldReceive('getWriteDriver')
            ->andReturn($driver);

        $table = new TableSchema('posts');
        $result = $table->dropConstraintSql($connection);
        $this->assertEmpty($result);
    }

    /**
     * Test generating column definitions
     */
    #[DataProvider('columnSqlProvider')]
    public function testColumnSql(string $name, array $data, string $expected): void
    {
        $driver = $this->getMockedDriver();
        $dialect = new SqliteSchemaDialect($driver);

        $table = new TableSchema('articles')->addColumn($name, $data);
        $this->assertSame($expected, $dialect->columnSql($table, $name));

        $data['name'] = $name;
        $this->assertSame($expected, $dialect->columnDefinitionSql($data));
    }

    /**
     * Test generating a column that is a primary key.
     */
    public function testColumnSqlPrimaryKey(): void
    {
        $driver = $this->getMockedDriver();
        $schema = new SqliteSchemaDialect($driver);

        $table = new TableSchema('articles');
        $table->addColumn('id', [
            'type' => 'integer',
            'null' => false,
            'length' => 11,
            'unsigned' => true,
        ])
            ->addConstraint('primary', [
                'type' => 'primary',
                'columns' => ['id'],
            ]);
        $result = $schema->columnSql($table, 'id');
        $this->assertSame('"id" INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT', $result);

        $result = $schema->constraintSql($table, 'primary');
        $this->assertSame('', $result, 'Integer primary keys are special in sqlite.');
    }

    /**
     * Test generating a bigint column that is a primary key.
     */
    public function testColumnSqlPrimaryKeyBigInt(): void
    {
        $driver = $this->getMockedDriver();
        $schema = new SqliteSchemaDialect($driver);

        $table = new TableSchema('articles');
        $table->addColumn('id', [
            'type' => 'biginteger',
            'null' => false,
        ])
            ->addConstraint('primary', [
                'type' => 'primary',
                'columns' => ['id'],
            ]);
        $result = $schema->columnSql($table, 'id');
        $this->assertSame('"id" BIGINT NOT NULL', $result);

        $result = $schema->constraintSql($table, 'primary');
        $this->assertSame('CONSTRAINT "primary" PRIMARY KEY ("id")', $result, 'Bigint primary keys are not special.');
    }

    /**
     * Provide data for testing constraintSql
     */
    public static function constraintSqlProvider(): array
    {
        return [
            [
                'primary',
                ['type' => 'primary', 'columns' => ['title']],
                'CONSTRAINT "primary" PRIMARY KEY ("title")',
            ],
            [
                'unique_idx',
                ['type' => 'unique', 'columns' => ['title', 'author_id']],
                'CONSTRAINT "unique_idx" UNIQUE ("title", "author_id")',
            ],
            [
                'author_id_idx',
                ['type' => 'foreign', 'columns' => ['author_id'], 'references' => ['authors', 'id']],
                'CONSTRAINT "author_id_idx" FOREIGN KEY ("author_id") '
                    . 'REFERENCES "authors" ("id") ON UPDATE RESTRICT ON DELETE RESTRICT',
            ],
            [
                'author_id_idx',
                [
                    'type' => 'foreign',
                    'columns' => ['author_id'],
                    'references' => ['authors', 'id'],
                    'update' => 'cascade',
                ],
                'CONSTRAINT "author_id_idx" FOREIGN KEY ("author_id") '
                    . 'REFERENCES "authors" ("id") ON UPDATE CASCADE ON DELETE RESTRICT',
            ],
            [
                'author_id_idx',
                [
                    'type' => 'foreign',
                    'columns' => ['author_id'],
                    'references' => ['authors', 'id'],
                    'update' => 'restrict',
                ],
                'CONSTRAINT "author_id_idx" FOREIGN KEY ("author_id") '
                    . 'REFERENCES "authors" ("id") ON UPDATE RESTRICT ON DELETE RESTRICT',
            ],
            [
                'author_id_idx',
                [
                    'type' => 'foreign',
                    'columns' => ['author_id'],
                    'references' => ['authors', 'id'],
                    'update' => 'setNull',
                ],
                'CONSTRAINT "author_id_idx" FOREIGN KEY ("author_id") '
                    . 'REFERENCES "authors" ("id") ON UPDATE SET NULL ON DELETE RESTRICT',
            ],
            [
                'author_id_idx',
                [
                    'type' => 'foreign',
                    'columns' => ['author_id'],
                    'references' => ['authors', 'id'],
                    'update' => 'noAction',
                ],
                'CONSTRAINT "author_id_idx" FOREIGN KEY ("author_id") '
                    . 'REFERENCES "authors" ("id") ON UPDATE NO ACTION ON DELETE RESTRICT',
            ],
            [
                'author_id_idx',
                [
                    'type' => 'foreign',
                    'columns' => ['author_id'],
                    'references' => ['authors', 'id'],
                    'update' => 'noAction',
                    'deferrable' => ForeignKey::DEFERRED,
                ],
                'CONSTRAINT "author_id_idx" FOREIGN KEY ("author_id") '
                    . 'REFERENCES "authors" ("id") ON UPDATE NO ACTION ON DELETE RESTRICT DEFERRABLE INITIALLY DEFERRED',
            ],
            [
                'author_id_check',
                ['type' => 'check', 'expression' => 'author_id > 0'],
                'CONSTRAINT "author_id_check" CHECK (author_id > 0)',
            ],
        ];
    }

    /**
     * Test the constraintSql method.
     */
    #[DataProvider('constraintSqlProvider')]
    public function testConstraintSql(string $name, array $data, string $expected): void
    {
        $driver = $this->getMockedDriver();
        $schema = new SqliteSchemaDialect($driver);

        $table = new TableSchema('articles')->addColumn('title', [
            'type' => 'string',
            'length' => 255,
        ])
            ->addColumn('author_id', [
                'type' => 'integer',
            ])
            ->addConstraint($name, $data);

        $this->assertSame($expected, $schema->constraintSql($table, $name));
    }

    /**
     * Provide data for testing indexSql
     */
    public static function indexSqlProvider(): array
    {
        return [
            [
                'author_idx',
                ['type' => 'index', 'columns' => ['title', 'author_id']],
                'CREATE INDEX "author_idx" ON "articles" ("title", "author_id")',
            ],
        ];
    }

    /**
     * Test the indexSql method.
     */
    #[DataProvider('indexSqlProvider')]
    public function testIndexSql(string $name, array $data, string $expected): void
    {
        $driver = $this->getMockedDriver();
        $schema = new SqliteSchemaDialect($driver);

        $table = new TableSchema('articles')->addColumn('title', [
            'type' => 'string',
            'length' => 255,
        ])
            ->addColumn('author_id', [
                'type' => 'integer',
            ])
            ->addIndex($name, $data);

        $this->assertSame($expected, $schema->indexSql($table, $name));
    }

    /**
     * Integration test for converting a Schema\Table into MySQL table creates.
     */
    public function testCreateSql(): void
    {
        $driver = $this->getMockedDriver();
        $connection = Mockery::mock(Connection::class)->makePartial();
        $connection->shouldReceive('getWriteDriver')
            ->andReturn($driver);

        $table = new TableSchema('articles')->addColumn('id', [
            'type' => 'integer',
            'null' => false,
        ])
            ->addColumn('title', [
                'type' => 'string',
                'null' => false,
            ])
            ->addColumn('body', ['type' => 'text'])
            ->addColumn('data', ['type' => 'json'])
            ->addColumn('created', 'datetime')
            ->addConstraint('primary', [
                'type' => 'primary',
                'columns' => ['id'],
            ])
            ->addIndex('title_idx', [
                'type' => 'index',
                'columns' => ['title'],
            ]);

        $expected = <<<SQL
            CREATE TABLE "articles" (
            "id" INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
            "title" VARCHAR NOT NULL,
            "body" TEXT,
            "data" TEXT,
            "created" DATETIME
            )
            SQL;
        $result = $table->createSql($connection);
        $this->assertCount(2, $result);
        $this->assertTextEquals($expected, $result[0]);
        $this->assertSame(
            'CREATE INDEX "title_idx" ON "articles" ("title")',
            $result[1],
        );
    }

    /**
     * Tests creating temporary tables
     */
    public function testCreateTemporary(): void
    {
        $driver = $this->getMockedDriver();
        $connection = Mockery::mock(Connection::class)->makePartial();
        $connection->shouldReceive('getWriteDriver')
            ->andReturn($driver);
        $table = new TableSchema('schema_articles')->addColumn('id', [
            'type' => 'integer',
            'null' => false,
        ]);
        $table->setTemporary(true);
        $sql = $table->createSql($connection);
        $this->assertStringContainsString('CREATE TEMPORARY TABLE', $sql[0]);
    }

    /**
     * Test primary key generation & auto-increment.
     */
    public function testCreateSqlCompositeIntegerKey(): void
    {
        $driver = $this->getMockedDriver();
        $connection = Mockery::mock(Connection::class)->makePartial();
        $connection->shouldReceive('getWriteDriver')
            ->andReturn($driver);

        $table = new TableSchema('articles_tags')->addColumn('article_id', [
            'type' => 'integer',
            'null' => false,
        ])
            ->addColumn('tag_id', [
                'type' => 'integer',
                'null' => false,
            ])
            ->addConstraint('primary', [
                'type' => 'primary',
                'columns' => ['article_id', 'tag_id'],
            ]);

        $expected = <<<SQL
            CREATE TABLE "articles_tags" (
            "article_id" INTEGER NOT NULL,
            "tag_id" INTEGER NOT NULL,
            CONSTRAINT "primary" PRIMARY KEY ("article_id", "tag_id")
            )
            SQL;
        $result = $table->createSql($connection);
        $this->assertCount(1, $result);
        $this->assertTextEquals($expected, $result[0]);

        // Sqlite only supports AUTO_INCREMENT on single column primary
        // keys. Ensure that schema data follows the limitations of Sqlite.
        $table = new TableSchema('composite_key')->addColumn('id', [
            'type' => 'integer',
            'null' => false,
            'autoIncrement' => true,
        ])
            ->addColumn('account_id', [
                'type' => 'integer',
                'null' => false,
            ])
            ->addConstraint('primary', [
                'type' => 'primary',
                'columns' => ['id', 'account_id'],
            ]);

        $expected = <<<SQL
            CREATE TABLE "composite_key" (
            "id" INTEGER NOT NULL,
            "account_id" INTEGER NOT NULL,
            CONSTRAINT "primary" PRIMARY KEY ("id", "account_id")
            )
            SQL;
        $result = $table->createSql($connection);
        $this->assertCount(1, $result);
        $this->assertTextEquals($expected, $result[0]);
    }

    public function testDropSql(): void
    {
        $driver = $this->getMockedDriver();
        $connection = Mockery::mock(Connection::class)->makePartial();
        $connection->shouldReceive('getWriteDriver')
            ->andReturn($driver);

        $table = new TableSchema('articles');
        $result = $table->dropSql($connection);
        $this->assertCount(1, $result);
        $this->assertSame('DROP TABLE "articles"', $result[0]);
    }

    /**
     * Test truncateSql()
     */
    public function testTruncateSql(): void
    {
        $driver = $this->getMockedDriver();
        $connection = Mockery::mock(Connection::class)->makePartial();
        $connection->shouldReceive('getWriteDriver')
            ->andReturn($driver);

        $statement = Mockery::mock(PDOStatement::class);
        $this->pdo
            ->shouldReceive('prepare')
            ->with('SELECT 1 FROM sqlite_master WHERE name = "sqlite_sequence"')
            ->once()
            ->andReturn($statement);
        $statement->shouldReceive('fetch')
            ->once()
            ->andReturn(['1']);
        $statement->shouldReceive('execute')->andReturn(true);

        $table = new TableSchema('articles');
        $result = $table->truncateSql($connection);
        $this->assertCount(2, $result);
        $this->assertSame('DELETE FROM sqlite_sequence WHERE name="articles"', $result[0]);
        $this->assertSame('DELETE FROM "articles"', $result[1]);
    }

    /**
     * Test truncateSql() with no sequences
     */
    public function testTruncateSqlNoSequences(): void
    {
        $driver = $this->getMockedDriver();
        $connection = Mockery::mock(Connection::class)->makePartial();
        $connection->shouldReceive('getWriteDriver')
            ->andReturn($driver);

        $statement = Mockery::mock(PDOStatement::class);
        $this->pdo
            ->shouldReceive('prepare')
            ->with('SELECT 1 FROM sqlite_master WHERE name = "sqlite_sequence"')
            ->once()
            ->andReturn($statement);
        $statement->shouldReceive('fetch')
            ->once()
            ->andReturn(false);
        $statement->shouldReceive('execute')->andReturn(true);

        $table = new TableSchema('articles');
        $result = $table->truncateSql($connection);
        $this->assertCount(1, $result);
        $this->assertSame('DELETE FROM "articles"', $result[0]);
    }

    /**
     * Get a schema instance with a mocked driver/pdo instances
     */
    protected function getMockedDriver(): Driver
    {
        $this->needsConnection();

        $this->pdo = Mockery::mock(PDO::class);
        $this->pdo
            ->shouldReceive('quote')
            ->andReturnUsing(function ($value): string {
                return '"' . $value . '"';
            });

        $driver = Mockery::mock(Sqlite::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();
        $driver->__construct();

        $driver->shouldReceive('createPdo')
            ->andReturn($this->pdo);

        $driver->connect();

        return $driver;
    }
}
