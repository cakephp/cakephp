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
use Cake\Database\Expression\FunctionExpression;
use Cake\Database\Expression\IdentifierExpression;
use Cake\Database\Expression\StringAggExpression;
use Cake\Database\Expression\StringExpression;
use Cake\Database\ExpressionInterface;
use Cake\Database\PostgresCompiler;
use Cake\Database\Query\InsertQuery;
use Cake\Database\Query\SelectQuery;
use Cake\Database\QueryCompiler;
use Cake\Database\Schema\PostgresSchemaDialect;
use Cake\Database\Schema\SchemaDialect;
use PDO;
use Throwable;

class Postgres extends Driver
{
    protected const int MAX_ALIAS_LENGTH = 63;

    /**
     * Base configuration settings for Postgres driver
     *
     * @var array<string, mixed>
     */
    protected array $baseConfig = [
        'persistent' => true,
        'host' => 'localhost',
        'username' => null,
        'password' => null,
        'database' => null,
        'schema' => 'public',
        'port' => 5432,
        'encoding' => 'utf8',
        'timezone' => null,
        'flags' => [],
        'init' => [],
        'ssl_key' => null,
        'ssl_cert' => null,
        'ssl_ca' => null,
        'ssl' => false,
        'ssl_mode' => null,
    ];

    /**
     * String used to start a database identifier quoting to make it safe
     */
    protected string $startQuote = '"';

    /**
     * String used to end a database identifier quoting to make it safe
     */
    protected string $endQuote = '"';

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

        $config['flags'] += [
            PDO::ATTR_PERSISTENT => $config['persistent'],
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ];

        if (empty($config['unix_socket'])) {
            $dsn = "pgsql:host={$config['host']};port={$config['port']};dbname={$config['database']}";
        } else {
            $dsn = "pgsql:dbname={$config['database']}";
        }

        if ($this->config['ssl']) {
            if ($this->config['ssl_mode']) {
                $dsn .= ';sslmode=' . $this->config['ssl_mode'];
            } else {
                $dsn .= ';sslmode=allow';
            }

            if ($this->config['ssl_key']) {
                $dsn .= ';sslkey=' . $this->config['ssl_key'];
            }
            if ($this->config['ssl_cert']) {
                $dsn .= ';sslcert=' . $this->config['ssl_cert'];
            }
            if ($this->config['ssl_ca']) {
                $dsn .= ';sslrootcert=' . $this->config['ssl_ca'];
            }
        }

        $this->pdo = $this->createPdo($dsn, $config);

        try {
            if (!empty($config['encoding'])) {
                $this->setEncoding($config['encoding']);
            }

            if (!empty($config['schema'])) {
                $this->setSchema($config['schema']);
            }

            if (!empty($config['timezone'])) {
                $config['init'][] = sprintf('SET timezone = %s', $this->getPdo()->quote($config['timezone']));
            }

            foreach ($config['init'] as $command) {
                /** @phpstan-ignore-next-line */
                $this->pdo->exec($command);
            }
        } catch (Throwable $e) {
            // Otherwise the next statement would use a partially configured connection.
            $this->disconnect();

            throw $e;
        }
    }

    /**
     * Returns whether php is able to use this driver for connecting to database
     *
     * @return bool true if it is valid to use this driver
     */
    public function enabled(): bool
    {
        return in_array('pgsql', PDO::getAvailableDrivers(), true);
    }

    /**
     * @inheritDoc
     */
    public function schemaDialect(): SchemaDialect
    {
        return $this->schemaDialect ??= new PostgresSchemaDialect($this);
    }

    /**
     * Sets connection encoding
     *
     * @param string $encoding The encoding to use.
     */
    public function setEncoding(string $encoding): void
    {
        $pdo = $this->getPdo();
        $pdo->exec('SET NAMES ' . $pdo->quote($encoding));
    }

    /**
     * Sets connection default schema, if any relation defined in a query is not fully qualified
     * postgres will fallback to looking the relation into defined default schema
     *
     * @param string $schema The schema names to set `search_path` to.
     */
    public function setSchema(string $schema): void
    {
        $pdo = $this->getPdo();
        $pdo->exec('SET search_path TO ' . $pdo->quote($schema));
    }

    /**
     * Get the SQL for disabling foreign keys.
     */
    public function disableForeignKeySQL(): string
    {
        return 'SET CONSTRAINTS ALL DEFERRED';
    }

    /**
     * @inheritDoc
     */
    public function enableForeignKeySQL(): string
    {
        return 'SET CONSTRAINTS ALL IMMEDIATE';
    }

    /**
     * @inheritDoc
     */
    public function supports(DriverFeature $feature): bool
    {
        return match ($feature) {
            DriverFeature::CTE,
            DriverFeature::JSON,
            DriverFeature::SAVEPOINT,
            DriverFeature::TRUNCATE_WITH_CONSTRAINTS,
            DriverFeature::WINDOW,
                => true,
            DriverFeature::STRING_AGG => true,
            DriverFeature::GROUP_CONCAT => false,
            DriverFeature::INTERSECT => true,
            DriverFeature::INTERSECT_ALL => true,
            DriverFeature::EXCEPT => true,
            DriverFeature::EXCEPT_ALL => true,
            DriverFeature::SET_OPERATIONS_ORDER_BY => true,
            DriverFeature::DISABLE_CONSTRAINT_WITHOUT_TRANSACTION => false,
            DriverFeature::OPTIMIZER_HINT_COMMENT => true,
            DriverFeature::CHECK_CONSTRAINTS => true,
            DriverFeature::CASE_SENSITIVE_QUOTED_IDENTIFIERS => true,
            DriverFeature::SUBQUERY_FILTER_DISTINCT => false,
        };
    }

    /**
     * @inheritDoc
     */
    protected function transformDistinct(SelectQuery $query): SelectQuery
    {
        return $query;
    }

    /**
     * @inheritDoc
     */
    protected function insertQueryTranslator(InsertQuery $query): InsertQuery
    {
        if (!$query->clause('epilog')) {
            $query->epilog('RETURNING *');
        }

        return $query;
    }

    /**
     * @inheritDoc
     */
    protected function expressionTranslators(): array
    {
        return [
            IdentifierExpression::class => 'transformIdentifierExpression',
            StringAggExpression::class => 'transformStringAggExpression',
            FunctionExpression::class => 'transformFunctionExpression',
            StringExpression::class => 'transformStringExpression',
        ];
    }

    /**
     * Receives a StringAggExpression and changes it so that it conforms to this
     * SQL dialect.
     *
     * @param \Cake\Database\Expression\StringAggExpression $expression The expression to convert.
     */
    protected function transformStringAggExpression(StringAggExpression $expression): void
    {
        $expression->setName('STRING_AGG')
            ->setSyntax(StringAggExpression::SYNTAX_STANDARD);
    }

    /**
     * Changes identifier expression into postgresql format.
     *
     * @param \Cake\Database\Expression\IdentifierExpression $expression The expression to transform.
     */
    protected function transformIdentifierExpression(IdentifierExpression $expression): void
    {
        $collation = $expression->getCollation();
        if ($collation) {
            // use trim() to work around expression being transformed multiple times
            $expression->setCollation('"' . trim($collation, '"') . '"');
        }
    }

    /**
     * Receives a FunctionExpression and changes it so that it conforms to this
     * SQL dialect.
     *
     * @param \Cake\Database\Expression\FunctionExpression $expression The function expression to convert
     *   to postgres SQL.
     */
    protected function transformFunctionExpression(FunctionExpression $expression): void
    {
        switch ($expression->getName()) {
            case 'CONCAT':
                $expression->iterateParts(function ($p) {
                    if (is_array($p)) {
                        return new FunctionExpression(
                            'CAST',
                            [$p['value']],
                            array_filter([$p['type']]),
                            'string',
                        )->setConjunction(' AS')
                            ->add(['text' => 'literal']);
                    }

                    return $p;
                });
                break;
            case 'DATEDIFF':
                $expression->setName('')
                    ->setConjunction('-')
                    ->iterateParts(function ($p): FunctionExpression {
                        if (is_string($p)) {
                            $p = ['value' => [$p => 'literal'], 'type' => null];
                        } elseif ($p instanceof ExpressionInterface) {
                            $p = ['value' => [$p], 'type' => null];
                        } else {
                            $p['value'] = [$p['value']];
                        }

                        return new FunctionExpression('DATE', $p['value'], [$p['type']]);
                    });
                break;
            case 'CURRENT_DATE':
                $time = new FunctionExpression('LOCALTIMESTAMP', [' 0 ' => 'literal']);
                $expression->setName('CAST')->setConjunction(' AS ')->add([$time, 'date' => 'literal']);
                break;
            case 'CURRENT_TIME':
                $time = new FunctionExpression('LOCALTIMESTAMP', [' 0 ' => 'literal']);
                $expression->setName('CAST')->setConjunction(' AS ')->add([$time, 'time' => 'literal']);
                break;
            case 'NOW':
                $expression->setName('LOCALTIMESTAMP')->add([' 0 ' => 'literal']);
                break;
            case 'RAND':
                $expression->setName('RANDOM');
                break;
            case 'DATE_ADD':
                $expression->setName('')
                    ->setConjunction(' + INTERVAL')
                    ->iterateParts(function ($p, $key) {
                        if ($key === 1) {
                            return sprintf("'%s'", $p);
                        }

                        return $p;
                    });
                break;
            case 'DAYOFWEEK':
                $expression->setName('EXTRACT')
                    ->setConjunction(' ')
                    ->add(['DOW FROM' => 'literal'], [], true)
                    ->add([') + (1' => 'literal']); // Postgres starts on index 0 but Sunday should be 1
                break;
            case 'JSON_VALUE':
                if (version_compare($this->version(), '17.0', '<')) {
                    $expression->setName('JSONB_PATH_QUERY')
                        ->iterateParts(function ($p, $key) {
                            if ($key === 0) {
                                return sprintf('%s::jsonb', $p);
                            }

                            return $p;
                        });
                }
                break;
        }
    }

    /**
     * Changes string expression into postgresql format.
     *
     * @param \Cake\Database\Expression\StringExpression $expression The string expression to transform.
     */
    protected function transformStringExpression(StringExpression $expression): void
    {
        // use trim() to work around expression being transformed multiple times
        $expression->setCollation('"' . trim($expression->getCollation(), '"') . '"');
    }

    /**
     * {@inheritDoc}
     *
     * @return \Cake\Database\PostgresCompiler
     */
    public function newCompiler(): QueryCompiler
    {
        return new PostgresCompiler();
    }
}
