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
namespace Cake\Database\Driver;

use Cake\Database\Driver;
use Cake\Database\Enum\DriverFeature;
use Cake\Database\Exception\DatabaseException;
use Cake\Database\Expression\DistinctComparisonExpression;
use Cake\Database\Expression\FunctionExpression;
use Cake\Database\Expression\StringAggExpression;
use Cake\Database\Query;
use Cake\Database\Query\SelectQuery;
use Cake\Database\Schema\MysqlSchemaDialect;
use Cake\Database\Schema\SchemaDialect;
use Cake\Database\StatementInterface;
use PDO;
use Pdo\Mysql as PdoMysql;
use Throwable;

/**
 * MySQL Driver
 */
class Mysql extends Driver
{
    /**
     * @inheritDoc
     */
    protected function expressionTranslators(): array
    {
        return [
            StringAggExpression::class => 'transformStringAggExpression',
            DistinctComparisonExpression::class => 'transformDistinctComparisonExpression',
            FunctionExpression::class => 'transformFunctionExpression',
        ];
    }

    /**
     * Translates IS [NOT] DISTINCT FROM into MySQL-specific syntax.
     *
     * @param \Cake\Database\Expression\DistinctComparisonExpression $expression The expression to translate.
     */
    protected function transformDistinctComparisonExpression(DistinctComparisonExpression $expression): void
    {
        $operator = strtoupper($expression->getOperator());
        if ($operator === 'IS NOT DISTINCT FROM') {
            $expression->setOperator('<=>');
        } elseif ($operator === 'IS DISTINCT FROM') {
            $expression->setOperator('<=>');
            $expression->setNot(true);
        }
    }

    /**
     * Translates portable string aggregation to MySQL specific syntax.
     *
     * @param \Cake\Database\Expression\StringAggExpression $expression The expression to translate.
     */
    protected function transformStringAggExpression(StringAggExpression $expression): void
    {
        if ($this->supports(DriverFeature::STRING_AGG)) {
            $expression
                ->setName('STRING_AGG')
                ->setSyntax(StringAggExpression::SYNTAX_STANDARD);

            return;
        }

        $expression
            ->setName('GROUP_CONCAT')
            ->setSyntax(StringAggExpression::SYNTAX_GROUP_CONCAT);
    }

    /**
     * Receives a FunctionExpression and changes it so that it conforms to this
     * SQL dialect.
     *
     * @param \Cake\Database\Expression\FunctionExpression $expression The function expression to convert.
     */
    protected function transformFunctionExpression(FunctionExpression $expression): void
    {
        switch ($expression->getName()) {
            case 'JSON_EXISTS':
                // MariaDB supports JSON_EXISTS natively
                if ($this instanceof Mariadb) {
                    break;
                }

                $path = null;
                $expression->iterateParts(function ($p, $key) use (&$path) {
                    if ($key === 1) {
                        $path = $p;

                        return null;
                    }

                    return $p;
                });

                $expression
                    ->setName('JSON_CONTAINS_PATH')
                    ->add(["'one'" => 'literal', $path]);
                break;
        }
    }

    /**
     * @inheritDoc
     */
    protected const int MAX_ALIAS_LENGTH = 256;

    /**
     * Base configuration settings for MySQL driver
     *
     * @var array<string, mixed>
     */
    protected array $baseConfig = [
        'persistent' => true,
        'host' => 'localhost',
        'username' => null,
        'password' => null,
        'database' => null,
        'port' => '3306',
        'flags' => [],
        'encoding' => 'utf8mb4',
        'timezone' => null,
        'init' => [],
    ];

    /**
     * String used to start a database identifier quoting to make it safe
     */
    protected string $startQuote = '`';

    /**
     * String used to end a database identifier quoting to make it safe
     */
    protected string $endQuote = '`';

    /**
     * Mapping of feature to db server version for feature availability checks.
     *
     * @var array<string, string>
     */
    protected array $featureVersions = [
        'json' => '5.7.0',
        'cte' => '8.0.0',
        'window' => '8.0.0',
        'string-agg' => '99.0.0',
        'intersect' => '8.0.31',
        'intersect-all' => '8.0.31',
        'except' => '8.0.31',
        'except-all' => '8.0.31',
        'check-constraints' => '8.0.16',
    ];

    /**
     * @inheritDoc
     */
    public function connect(): void
    {
        if ($this->pdo !== null) {
            return;
        }
        $config = $this->config;

        if (empty($config['database'])) {
            throw new DatabaseException('Missing "database" name to connect to.');
        }

        if ($config['timezone'] === 'UTC') {
            $config['timezone'] = '+0:00';
        }

        if (!empty($config['timezone'])) {
            $config['init'][] = sprintf("SET time_zone = '%s'", $config['timezone']);
        }

        $config['flags'] += [
            PDO::ATTR_PERSISTENT => $config['persistent'],
            PdoMysql::ATTR_USE_BUFFERED_QUERY => true,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ];

        if (!empty($config['ssl_key']) && !empty($config['ssl_cert'])) {
            $config['flags'][PdoMysql::ATTR_SSL_KEY] = $config['ssl_key'];
            $config['flags'][PdoMysql::ATTR_SSL_CERT] = $config['ssl_cert'];
        }
        if (!empty($config['ssl_ca'])) {
            $config['flags'][PdoMysql::ATTR_SSL_CA] = $config['ssl_ca'];
        }

        if (empty($config['unix_socket'])) {
            $dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['database']}";
        } else {
            $dsn = "mysql:unix_socket={$config['unix_socket']};dbname={$config['database']}";
        }

        if (!empty($config['encoding'])) {
            $dsn .= ";charset={$config['encoding']}";
        }

        $this->pdo = $this->createPdo($dsn, $config);

        try {
            if (!empty($config['init'])) {
                foreach ((array)$config['init'] as $command) {
                    $this->pdo->exec($command);
                }
            }
        } catch (Throwable $e) {
            // Otherwise the next statement would use a partially configured connection.
            $this->disconnect();

            throw $e;
        }
    }

    /**
     * @inheritDoc
     */
    public function run(Query $query): StatementInterface
    {
        $statement = $this->prepare($query);
        $query->getValueBinder()->attachTo($statement);

        if ($query instanceof SelectQuery) {
            try {
                $this->getPdo()->setAttribute(PdoMysql::ATTR_USE_BUFFERED_QUERY, $query->isBufferedResultsEnabled());
                $this->executeStatement($statement);
            } finally {
                $this->getPdo()->setAttribute(PdoMysql::ATTR_USE_BUFFERED_QUERY, true);
            }
        } else {
            $this->executeStatement($statement);
        }

        return $statement;
    }

    /**
     * Returns whether php is able to use this driver for connecting to database
     *
     * @return bool true if it is valid to use this driver
     */
    public function enabled(): bool
    {
        return in_array('mysql', PDO::getAvailableDrivers(), true);
    }

    /**
     * @inheritDoc
     */
    public function schemaDialect(): SchemaDialect
    {
        return $this->schemaDialect ??= new MysqlSchemaDialect($this);
    }

    /**
     * @inheritDoc
     */
    public function schema(): string
    {
        return $this->config['database'];
    }

    /**
     * Get the SQL for disabling foreign keys.
     */
    public function disableForeignKeySQL(): string
    {
        return 'SET foreign_key_checks = 0';
    }

    /**
     * @inheritDoc
     */
    public function enableForeignKeySQL(): string
    {
        return 'SET foreign_key_checks = 1';
    }

    /**
     * @inheritDoc
     */
    public function supports(DriverFeature $feature): bool
    {
        $versionCompare = function () use ($feature): bool {
            return version_compare(
                $this->version(),
                $this->featureVersions[$feature->value],
                '>=',
            );
        };

        return match ($feature) {
            DriverFeature::DISABLE_CONSTRAINT_WITHOUT_TRANSACTION,
            DriverFeature::SAVEPOINT => true,

            DriverFeature::TRUNCATE_WITH_CONSTRAINTS,
            DriverFeature::CASE_SENSITIVE_QUOTED_IDENTIFIERS,
            DriverFeature::SUBQUERY_FILTER_DISTINCT => false,

            DriverFeature::CTE,
            DriverFeature::JSON,
            DriverFeature::WINDOW => $versionCompare(),
            DriverFeature::STRING_AGG => $versionCompare(),
            DriverFeature::GROUP_CONCAT => true,
            DriverFeature::INTERSECT => $versionCompare(),
            DriverFeature::INTERSECT_ALL => $versionCompare(),
            DriverFeature::EXCEPT => $versionCompare(),
            DriverFeature::EXCEPT_ALL => $versionCompare(),
            DriverFeature::CHECK_CONSTRAINTS => $versionCompare(),
            DriverFeature::SET_OPERATIONS_ORDER_BY => true,
            DriverFeature::OPTIMIZER_HINT_COMMENT => true,
        };
    }
}
