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
use Cake\Database\Expression\FunctionExpression;
use Cake\Database\Expression\StringAggExpression;
use Cake\Database\Expression\TupleComparison;
use Cake\Database\ExpressionInterface;
use Cake\Database\Schema\SchemaDialect;
use Cake\Database\Schema\SqliteSchemaDialect;
use Cake\Database\Statement\SqliteStatement;
use InvalidArgumentException;
use PDO;
use Throwable;

class Sqlite extends Driver
{
    use TupleComparisonTranslatorTrait;

    /**
     * @inheritDoc
     */
    protected const string STATEMENT_CLASS = SqliteStatement::class;

    /**
     * Base configuration settings for Sqlite driver
     *
     * - `mask` The mask used for created database
     *
     * @var array<string, mixed>
     */
    protected array $baseConfig = [
        'persistent' => false,
        'username' => null,
        'password' => null,
        'database' => ':memory:',
        'encoding' => 'utf8',
        'mask' => 0o644,
        'cache' => null,
        'mode' => null,
        'flags' => [],
        'init' => [],
    ];

    /**
     * Whether the connected server supports window functions.
     */
    protected ?bool $supportsWindowFunctions = null;

    /**
     * String used to start a database identifier quoting to make it safe
     */
    protected string $startQuote = '"';

    /**
     * String used to end a database identifier quoting to make it safe
     */
    protected string $endQuote = '"';

    /**
     * Mapping of date parts.
     *
     * @var array<string, string>
     */
    protected array $dateParts = [
        'day' => 'd',
        'hour' => 'H',
        'month' => 'm',
        'minute' => 'M',
        'second' => 'S',
        'week' => 'W',
        'year' => 'Y',
    ];

    /**
     * Mapping of feature to db server version for feature availability checks.
     *
     * @var array<string, string>
     */
    protected array $featureVersions = [
        'cte' => '3.8.3',
        'string-agg' => '3.44.0',
        'window' => '3.28.0',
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
        $config['flags'] += [
            PDO::ATTR_PERSISTENT => $config['persistent'],
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ];
        if (!is_string($config['database']) || $config['database'] === '') {
            $name = $config['name'] ?? 'unknown';
            throw new InvalidArgumentException(
                "The `database` key for the `{$name}` SQLite connection needs to be a non-empty string.",
            );
        }

        $chmodFile = !$this->isInMemory() && !file_exists($config['database']);

        $params = [];
        if ($config['cache']) {
            $params[] = 'cache=' . $config['cache'];
        }
        if ($config['mode']) {
            $params[] = 'mode=' . $config['mode'];
        }

        if ($params !== []) {
            $dsn = 'sqlite:file:' . $config['database'] . '?' . implode('&', $params);
        } else {
            $dsn = 'sqlite:' . $config['database'];
        }

        $this->pdo = $this->createPdo($dsn, $config);
        if ($chmodFile) {
            // phpcs:disable
            @chmod($config['database'], $config['mask']);
            // phpcs:enable
        }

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
     * Returns whether the database is configured to run in memory.
     *
     * @internal
     */
    public function isInMemory(): bool
    {
        return $this->config['database'] === ':memory:' || $this->config['mode'] === 'memory';
    }

    /**
     * Returns whether php is able to use this driver for connecting to database
     *
     * @return bool true if it is valid to use this driver
     */
    public function enabled(): bool
    {
        return in_array('sqlite', PDO::getAvailableDrivers(), true);
    }

    /**
     * Get the SQL for disabling foreign keys.
     */
    public function disableForeignKeySQL(): string
    {
        return 'PRAGMA foreign_keys = OFF';
    }

    /**
     * @inheritDoc
     */
    public function enableForeignKeySQL(): string
    {
        return 'PRAGMA foreign_keys = ON';
    }

    /**
     * @inheritDoc
     */
    public function supports(DriverFeature $feature): bool
    {
        return match ($feature) {
            DriverFeature::DISABLE_CONSTRAINT_WITHOUT_TRANSACTION,
            DriverFeature::SAVEPOINT,
            DriverFeature::TRUNCATE_WITH_CONSTRAINTS,
            DriverFeature::GROUP_CONCAT,
            DriverFeature::INTERSECT,
            DriverFeature::EXCEPT,
            DriverFeature::CHECK_CONSTRAINTS,
            DriverFeature::CASE_SENSITIVE_QUOTED_IDENTIFIERS => true,

            DriverFeature::JSON,
            DriverFeature::INTERSECT_ALL,
            DriverFeature::EXCEPT_ALL,
            DriverFeature::SET_OPERATIONS_ORDER_BY,
            DriverFeature::OPTIMIZER_HINT_COMMENT,
            DriverFeature::SUBQUERY_FILTER_DISTINCT,
            DriverFeature::NAMED_LOCKS => false,

            DriverFeature::CTE,
            DriverFeature::STRING_AGG,
            DriverFeature::WINDOW => version_compare(
                $this->version(),
                $this->featureVersions[$feature->value],
                '>=',
            ),
        };
    }

    /**
     * @inheritDoc
     */
    public function schemaDialect(): SchemaDialect
    {
        return $this->schemaDialect ??= new SqliteSchemaDialect($this);
    }

    /**
     * @inheritDoc
     */
    protected function expressionTranslators(): array
    {
        return [
            StringAggExpression::class => 'transformStringAggExpression',
            FunctionExpression::class => 'transformFunctionExpression',
            TupleComparison::class => 'transformTupleComparison',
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
        $expression
            ->setName($this->supports(DriverFeature::STRING_AGG) ? 'STRING_AGG' : 'GROUP_CONCAT')
            ->setSyntax(StringAggExpression::SYNTAX_STANDARD);
    }

    /**
     * Receives a FunctionExpression and changes it so that it conforms to this
     * SQL dialect.
     *
     * @param \Cake\Database\Expression\FunctionExpression $expression The function expression to convert to TSQL.
     */
    protected function transformFunctionExpression(FunctionExpression $expression): void
    {
        switch ($expression->getName()) {
            case 'CONCAT':
                // CONCAT function is expressed as exp1 || exp2
                $expression->setName('')->setConjunction(' ||');
                break;
            case 'DATEDIFF':
                $expression
                    ->setName('ROUND')
                    ->setConjunction('-')
                    ->iterateParts(function ($p): FunctionExpression {
                        if (is_string($p)) {
                            return new FunctionExpression('JULIANDAY', [$p => 'literal']);
                        }
                        if ($p instanceof ExpressionInterface) {
                            return new FunctionExpression('JULIANDAY', [$p]);
                        }

                        return new FunctionExpression('JULIANDAY', [$p['value']], [$p['type']]);
                    });
                break;
            case 'NOW':
                $expression->setName('DATETIME')->add(["'now'" => 'literal']);
                break;
            case 'RAND':
                // RANDOM() returns a 64-bit integer. Its lower 53 bits (& 2^53 - 1), the precision of a float,
                // divided by 2^53 give a float in [0, 1)
                $expression
                    ->setName('')
                    ->add(['(RANDOM() & 9007199254740991) / 9007199254740992.0' => 'literal'], [], true);
                break;
            case 'CURRENT_DATE':
                $expression->setName('DATE')->add(["'now'" => 'literal']);
                break;
            case 'CURRENT_TIME':
                $expression->setName('TIME')->add(["'now'" => 'literal']);
                break;
            case 'EXTRACT':
                $expression
                    ->setName('STRFTIME')
                    ->setConjunction(' ,')
                    ->iterateParts(function ($p, $key) {
                        if ($key === 0) {
                            $value = rtrim(strtolower($p), 's');
                            if (isset($this->dateParts[$value])) {
                                $p = ['value' => '%' . $this->dateParts[$value], 'type' => null];
                            }
                        }

                        return $p;
                    });
                break;
            case 'DATE_ADD':
                $expression
                    ->setName('DATETIME')
                    ->setConjunction(',')
                    ->iterateParts(function ($p, $key) {
                        if ($key === 1) {
                            // SQLite has no modifier for weeks
                            if (is_string($p) && preg_match('/^(-?[0-9]+) weeks?$/i', $p, $matches)) {
                                $p = (int)$matches[1] * 7 . ' days';
                            }

                            return ['value' => $p, 'type' => null];
                        }

                        return $p;
                    });
                break;
            case 'DAYOFWEEK':
                $expression
                    ->setName('STRFTIME')
                    ->setConjunction(' ')
                    ->add(["'%w', " => 'literal'], [], true)
                    ->add([') + (1' => 'literal']); // Sqlite starts on index 0 but Sunday should be 1
                break;
            case 'JSON_VALUE':
                $expression->setName('JSON_EXTRACT');
                break;
        }
    }
}
