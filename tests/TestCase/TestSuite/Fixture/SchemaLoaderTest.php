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
 * @since         4.3.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\TestSuite\Fixture;

use Cake\Database\Connection;
use Cake\Database\Driver;
use Cake\Database\Driver\Sqlite;
use Cake\Database\Schema\CheckConstraint;
use Cake\Database\Schema\ForeignKey;
use Cake\Database\Schema\TableSchema;
use Cake\Datasource\ConnectionManager;
use Cake\Log\Engine\ArrayLog;
use Cake\TestSuite\ConnectionHelper;
use Cake\TestSuite\Fixture\SchemaLoader;
use Cake\TestSuite\TestCase;
use Closure;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

class SchemaLoaderTest extends TestCase
{
    /**
     * @var \Cake\TestSuite\Fixture\SchemaLoader
     */
    protected $loader;

    protected $truncateDbFile = TMP . 'schema_loader_test.sqlite';

    protected function setUp(): void
    {
        parent::setUp();

        $this->loader = new SchemaLoader();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        ConnectionHelper::dropTables('test', ['schema_loader_test_one', 'schema_loader_test_two']);
        ConnectionManager::drop('test_schema_loader');

        if (file_exists($this->truncateDbFile)) {
            unlink($this->truncateDbFile);
        }
    }

    /**
     * Tests loading schema files.
     */
    public function testLoadSqlFiles(): void
    {
        $connection = ConnectionManager::get('test');

        $schemaFiles[] = $this->createSchemaFile('schema_loader_test_one');
        $schemaFiles[] = $this->createSchemaFile('schema_loader_test_two');

        $this->loader->loadSqlFiles($schemaFiles, 'test', false, false);

        $connection = ConnectionManager::get('test');
        $tables = $connection->getSchemaCollection()->listTables();
        $this->assertContains('schema_loader_test_one', $tables);
        $this->assertContains('schema_loader_test_two', $tables);
    }

    /**
     * Tests loading missing files.
     */
    public function testLoadMissingFile(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->loader->loadSqlFiles('missing_schema_file.sql', 'test', false, false);
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testChildProcessPreservesSharedSchema(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');
        ConnectionManager::setConfig('test_schema_loader', [
            'className' => Connection::class,
            'driver' => Sqlite::class,
            'database' => $this->truncateDbFile,
        ]);
        $connection = ConnectionManager::get('test_schema_loader');
        $connection->execute('CREATE TABLE parent_table (id INTEGER PRIMARY KEY)');

        $this->loader->loadInternalFile(__DIR__ . '/test_schema.php', 'test_schema_loader');
        $this->assertSame(['parent_table'], $connection->getSchemaCollection()->listTables());

        $this->loader->loadSqlFiles([], 'test_schema_loader');
        $this->assertSame(['parent_table'], $connection->getSchemaCollection()->listTables());
    }

    public static function inMemoryDatabaseProvider(): array
    {
        return [
            'private' => [['database' => ':memory:']],
            'named with shared cache' => [['database' => 'schema_loader', 'mode' => 'memory', 'cache' => 'shared']],
        ];
    }

    /**
     * Even a named in-memory database can only be shared within the same process.
     *
     * @param array<string, string> $config SQLite database settings.
     */
    #[DataProvider('inMemoryDatabaseProvider')]
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testChildProcessLoadsInMemorySchema(array $config): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');
        ConnectionManager::setConfig('test_schema_loader', [
            'className' => Connection::class,
            'driver' => Sqlite::class,
        ] + $config);

        $this->loader->loadInternalFile(__DIR__ . '/test_schema.php', 'test_schema_loader');

        $connection = ConnectionManager::get('test_schema_loader');
        $this->assertContains('schema_generator', $connection->getSchemaCollection()->listTables());
    }

    /**
     * Tests dropping and truncating tables during schema load.
     */
    public function testDropTruncateTables(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');
        ConnectionManager::setConfig('test_schema_loader', [
            'className' => Connection::class,
            'driver' => Sqlite::class,
            'database' => ':memory:',
        ]);

        $schemaFile = $this->createSchemaFile('schema_loader_first');
        $this->loader->loadSqlFiles($schemaFile, 'test_schema_loader', true, true);
        $connection = ConnectionManager::get('test_schema_loader');

        $result = $connection->getSchemaCollection()->listTables();
        $this->assertEquals(['schema_loader_first'], $result);

        $schemaFile = $this->createSchemaFile('schema_loader_second');
        $this->loader->loadSqlFiles($schemaFile, 'test_schema_loader', true, true);

        $result = $connection->getSchemaCollection()->listTables();
        $this->assertEquals(['schema_loader_second'], $result);

        $statement = $connection->execute('SELECT * FROM schema_loader_second');
        $result = $statement->fetchAll();
        $this->assertCount(0, $result, 'Table should be empty.');
    }

    /**
     * loadInternalFile() must disable constraints via
     * ConnectionHelper::runWithoutConstraints() rather than calling
     * Connection::disableConstraints() directly, so that drivers requiring
     * a transaction wrapper (e.g. Postgres) don't emit a warning.
     *
     * loadInternalFile() drops every table on the given connection, so it
     * can't safely run against the shared `test` connection (it would wipe
     * every fixture table for the rest of the suite) - it needs an isolated
     * connection, same as the other tests in this file. That means this
     * test can only exercise the "driver supports it directly" branch for
     * real; the "driver requires a transaction" branch (Postgres) is
     * already proven against a real Postgres connection by
     * ConnectionHelperTest::testRunWithoutConstraintsWrapsInTransactionWhenDriverRequiresIt(),
     * since loadInternalFile() delegates straight to
     * ConnectionHelper::runWithoutConstraints() for this.
     *
     * @link https://github.com/cakephp/cakephp/issues/19474
     */
    public function testLoadInternalFileDisablesConstraintsViaConnectionHelper(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');
        ConnectionManager::setConfig('test_schema_loader', [
            'className' => Connection::class,
            'driver' => Sqlite::class,
            'database' => ':memory:',
        ]);
        $connection = ConnectionManager::get('test_schema_loader');
        $this->assertInstanceOf(Connection::class, $connection);
        $driver = $connection->getWriteDriver();

        $queries = $this->captureQueries($driver, function (): void {
            $this->loader->loadInternalFile(__DIR__ . '/test_schema.php', 'test_schema_loader');
        });

        $tables = $connection->getSchemaCollection()->listTables();
        $this->assertContains('schema_generator', $tables);
        $this->assertSame(
            [$driver->disableForeignKeySQL(), $driver->enableForeignKeySQL()],
            $this->filterQueries($queries, $driver),
            'Constraint disabling must go through ConnectionHelper::runWithoutConstraints().',
        );
    }

    public function testLoadInternalFiles(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');
        ConnectionManager::setConfig('test_schema_loader', [
            'className' => Connection::class,
            'driver' => Sqlite::class,
            'database' => ':memory:',
        ]);

        $this->loader->loadInternalFile(__DIR__ . '/test_schema.php', 'test_schema_loader');

        $connection = ConnectionManager::get('test_schema_loader');
        /** @var \Cake\Database\Schema\Collection $schema */
        $schema = $connection->getSchemaCollection();
        $tables = $schema->listTables();
        $this->assertContains('schema_generator', $tables);
        $this->assertContains('schema_generator_comment', $tables);

        $table = $schema->describe('schema_generator');

        $constraint = $table->constraint('checked_relation_id');
        $this->assertInstanceOf(CheckConstraint::class, $constraint);
        $this->assertSame('checked_relation_id', $constraint->getName());
        $this->assertSame('relation_id > 1', $constraint->getExpression());

        $key = $table->constraint('relation_fk');
        $this->assertInstanceOf(ForeignKey::class, $key);
        $this->assertSame('relation_fk', $key->getName());
        $this->assertEquals(['relation_id'], $key->getColumns());
    }

    protected function createSchemaFile(string $tableName): string
    {
        $connection = ConnectionManager::get('test');

        $schema = new TableSchema($tableName);
        $schema
            ->addColumn('id', 'integer')
            ->addColumn('name', 'string');

        $query = $schema->createSql($connection)[0] . ';';
        $query .= "\nINSERT INTO {$tableName} (id, name) VALUES (1, 'testing');";
        $tmpFile = tempnam(sys_get_temp_dir(), 'SchemaLoaderTest');
        file_put_contents($tmpFile, $query);

        return $tmpFile;
    }

    /**
     * Runs $callback while capturing the SQL statements $driver logs, in order.
     *
     * @return array<string>
     */
    private function captureQueries(Driver $driver, Closure $callback): array
    {
        $logger = new ArrayLog();
        $driver->setLogger($logger);

        try {
            $callback();
        } finally {
            $driver->disableQueryLogging();
        }

        return array_map(
            static fn(string $message): string => str_starts_with($message, 'debug: ') ? substr($message, 7) : $message,
            $logger->read(),
        );
    }

    /**
     * Narrows a captured query log down to the statements relevant to
     * constraint disabling and transaction boundaries, preserving order.
     *
     * @param array<string> $queries
     * @return array<string>
     */
    private function filterQueries(array $queries, Driver $driver): array
    {
        $relevant = ['BEGIN', 'COMMIT', $driver->disableForeignKeySQL(), $driver->enableForeignKeySQL()];

        return array_values(array_filter(
            $queries,
            fn(string $query): bool => in_array($query, $relevant, true),
        ));
    }
}
