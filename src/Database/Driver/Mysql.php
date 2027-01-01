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
use Cake\Database\DriverFeatureEnum;
use Cake\Database\Expression\DistinctComparisonExpression;
use Cake\Database\Expression\FunctionExpression;
use Cake\Database\Expression\StringAggExpression;
use Cake\Database\IdentifierShortener;
use Cake\Database\Query;
use Cake\Database\Query\SelectQuery;
use Cake\Database\Schema\MysqlSchemaDialect;
use Cake\Database\Schema\SchemaDialect;
use Cake\Database\StatementInterface;
use PDO;
use Pdo\Mysql as PdoMysql;
use Throwable;
use function Cake\Core\deprecationWarning;

/**
 * MySQL Driver
 */
class Mysql extends Driver
{
    /**
     * @inheritDoc
     */
    protected function _expressionTranslators(): array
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
        if ($this->supports(DriverFeatureEnum::STRING_AGG)) {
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
     * @return void
     */
    protected function transformFunctionExpression(FunctionExpression $expression): void
    {
        switch ($expression->getName()) {
            case 'JSON_EXISTS':
                // MariaDB supports JSON_EXISTS natively
                if ($this->isMariadb()) {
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
    protected const MAX_ALIAS_LENGTH = 256;

    /**
     * Maximum length of table, column and common table expression names.
     *
     * @var int
     */
    protected const MAX_IDENTIFIER_LENGTH = 64;

    /**
     * Server type MySQL
     *
     * @deprecated 5.5.0 Use Mariadb Driver instead of this symbol.
     * @var string
     */
    protected const SERVER_TYPE_MYSQL = 'mysql';

    /**
     * Server type MariaDB
     *
     * @deprecated 5.5.0 Use Mariadb Driver instead of this symbol.
     * @var string
     */
    protected const SERVER_TYPE_MARIADB = 'mariadb';

    /**
     * Base configuration settings for MySQL driver
     *
     * @var array<string, mixed>
     */
    protected array $_baseConfig = [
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
    ];

    /**
     * String used to start a database identifier quoting to make it safe
     */
    protected string $_startQuote = '`';

    /**
     * String used to end a database identifier quoting to make it safe
     */
    protected string $_endQuote = '`';

    /**
     * Server type.
     *
     * If the underlying server is MariaDB, its value will get set to `'mariadb'`
     * after `version()` method is called.
     *
     * @deprecated 5.5.0 Use Mariadb Driver instead of this symbol.
     */
    protected string $serverType = self::SERVER_TYPE_MYSQL;

    /**
     * Mapping of feature to db server version for feature availability checks.
     *
     * @var array<string, array<string, string>>
     * @todo Simplify this in 6.x when MySQL and Maria separation is completed.
     */
    protected array $featureVersions = [
        'mysql' => [
            'json' => '5.7.0',
            'cte' => '8.0.0',
            'window' => '8.0.0',
            'string-agg' => '99.0.0',
            'intersect' => '8.0.31',
            'intersect-all' => '8.0.31',
            'except' => '8.0.31',
            'except-all' => '8.0.31',
            'check-constraints' => '8.0.16',
            'named-locks' => '5.7.5',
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
            'check-constraints' => '10.2.1',
            'named-locks' => '10.0.2',
        ],
    ];

    /**
     * @inheritDoc
     */
    public function connect(): void
    {
        if ($this->pdo !== null) {
            return;
        }
        $config = $this->_config;

        if ($config['timezone'] === 'UTC') {
            $config['timezone'] = '+0:00';
        }

        if (!empty($config['timezone'])) {
            $config['init'][] = sprintf("SET time_zone = '%s'", $config['timezone']);
        }

        $config['flags'] += [
            PDO::ATTR_PERSISTENT => $config['persistent'],
            $this->attrUseBufferedQueryId() => true,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ];

        if (!empty($config['ssl_key']) && !empty($config['ssl_cert'])) {
            $config['flags'][$this->attrSslKeyId()] = $config['ssl_key'];
            $config['flags'][$this->attrSslCertId()] = $config['ssl_cert'];
        }
        if (!empty($config['ssl_ca'])) {
            $config['flags'][$this->attrSslCaId()] = $config['ssl_ca'];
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
                $this->getPdo()->setAttribute($this->attrUseBufferedQueryId(), $query->isBufferedResultsEnabled());
                $this->executeStatement($statement);
            } finally {
                $this->getPdo()->setAttribute($this->attrUseBufferedQueryId(), true);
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
        return $this->_schemaDialect ?? ($this->_schemaDialect = new MysqlSchemaDialect($this));
    }

    /**
     * @inheritDoc
     */
    public function schema(): string
    {
        return $this->_config['database'];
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
    public function supports(DriverFeatureEnum $feature): bool
    {
        $versionCompare = function () use ($feature) {
            return version_compare(
                $this->version(),
                $this->featureVersions[$this->serverType][$feature->value],
                '>=',
            );
        };

        return match ($feature) {
            DriverFeatureEnum::DISABLE_CONSTRAINT_WITHOUT_TRANSACTION,
            DriverFeatureEnum::SAVEPOINT => true,

            DriverFeatureEnum::TRUNCATE_WITH_CONSTRAINTS => false,

            DriverFeatureEnum::CTE,
            DriverFeatureEnum::JSON,
            DriverFeatureEnum::WINDOW => $versionCompare(),
            DriverFeatureEnum::STRING_AGG => $versionCompare(),
            DriverFeatureEnum::GROUP_CONCAT => true,
            DriverFeatureEnum::INTERSECT => $versionCompare(),
            DriverFeatureEnum::INTERSECT_ALL => $versionCompare(),
            DriverFeatureEnum::EXCEPT => $versionCompare(),
            DriverFeatureEnum::EXCEPT_ALL => $versionCompare(),
            DriverFeatureEnum::CHECK_CONSTRAINTS => $versionCompare(),
            DriverFeatureEnum::NAMED_LOCKS => $versionCompare(),
            DriverFeatureEnum::SET_OPERATIONS_ORDER_BY => true,
            DriverFeatureEnum::OPTIMIZER_HINT_COMMENT => true,
            DriverFeatureEnum::CASE_SENSITIVE_QUOTED_IDENTIFIERS => false,
            DriverFeatureEnum::SUBQUERY_FILTER_DISTINCT => $this->isMariaDb(),
        };
    }

    /**
     * Returns true if the connected server is MariaDB.
     */
    public function isMariadb(): bool
    {
        $this->version();

        $isMaria = $this->serverType === static::SERVER_TYPE_MARIADB;
        if ($isMaria) {
            deprecationWarning(
                '5.5.0',
                'MySQL and Mariadb now have separate drivers.' .
                'Use `instanceof Mariadb` instead for runtime checks, ' .
                'and set `"driver" => Mariadb::class` in your connection configuration.',
            );
        }

        return $isMaria;
    }

    /**
     * Returns connected server version.
     */
    public function version(): string
    {
        if ($this->_version === null) {
            $this->_version = (string)$this->getPdo()->getAttribute(PDO::ATTR_SERVER_VERSION);

            if (preg_match('/^(?:5\.5\.5-)?(\d+\.\d+\.\d+.*-MariaDB[^:]*)/', $this->_version, $matches)) {
                // TODO remove this in 6.x when mysql and mariadb separation is complete.
                $this->serverType = static::SERVER_TYPE_MARIADB;
                $this->_version = $matches[1];
            }
        }

        return $this->_version;
    }

    /**
     * Get PDO ATTR_SSL_KEY id.
     */
    private function attrSslKeyId(): int
    {
        return PHP_VERSION_ID < 80400 ? PDO::MYSQL_ATTR_SSL_KEY : PdoMysql::ATTR_SSL_KEY;
    }

    /**
     * Get PDO ATTR_SSL_CERT id.
     */
    private function attrSslCertId(): int
    {
        return PHP_VERSION_ID < 80400 ? PDO::MYSQL_ATTR_SSL_CERT : PdoMysql::ATTR_SSL_CERT;
    }

    /**
     * Get PDO ATTR_SSL_CA id.
     */
    private function attrSslCaId(): int
    {
        return PHP_VERSION_ID < 80400 ? PDO::MYSQL_ATTR_SSL_CA : PdoMysql::ATTR_SSL_CA;
    }

    /**
     * Get PDO ATTR_USE_BUFFERED_QUERY id.
     */
    private function attrUseBufferedQueryId(): int
    {
        return PHP_VERSION_ID < 80400 ? PDO::MYSQL_ATTR_USE_BUFFERED_QUERY : PdoMysql::ATTR_USE_BUFFERED_QUERY;
    }

    /**
     * @inheritDoc
     */
    protected function createIdentifierShortener(int $maxLength): IdentifierShortener
    {
        // Aliases can be 256 characters long, but common table expression names are limited
        // to 64 like table names. Shortening everything over 64 characters keeps references
        // to them consistent, and real table and column names can not be longer than that.
        // MySQL strings use backslash escapes and can be double quoted.
        return new IdentifierShortener(min($maxLength, static::MAX_IDENTIFIER_LENGTH), true);
    }
}
