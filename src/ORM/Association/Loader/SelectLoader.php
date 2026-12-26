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
 * @since         3.4.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\ORM\Association\Loader;

use Cake\Database\Driver\Mysql;
use Cake\Database\Exception\DatabaseException;
use Cake\Database\Expression\AggregateExpression;
use Cake\Database\Expression\FieldInterface;
use Cake\Database\Expression\IdentifierExpression;
use Cake\Database\Expression\QueryExpression;
use Cake\Database\Expression\TupleComparison;
use Cake\Database\ExpressionInterface;
use Cake\Database\PostgresCompiler;
use Cake\Database\ValueBinder;
use Cake\ORM\Association;
use Cake\ORM\Query\SelectQuery;
use Closure;

/**
 * Implements the logic for loading an association using a SELECT query
 *
 * @internal
 */
class SelectLoader
{
    /**
     * The alias of the association loading the results
     */
    protected string $alias;

    /**
     * The alias of the source association
     */
    protected string $sourceAlias;

    /**
     * The alias of the target association
     */
    protected string $targetAlias;

    /**
     * The foreignKey to the target association
     */
    protected array|string $foreignKey;

    /**
     * The strategy to use for loading, either select or subquery
     */
    protected string $strategy;

    /**
     * The binding key for the source association.
     */
    protected array|string $bindingKey;

    /**
     * A callable that will return a query object used for loading the association results
     *
     * @var callable
     */
    protected $finder;

    /**
     * The type of the association triggering the load
     */
    protected string $associationType;

    /**
     * The sorting options for loading the association
     *
     * @var \Cake\Database\ExpressionInterface|\Closure|array|string|null
     */
    protected ExpressionInterface|Closure|array|string|null $sort = null;

    /**
     * Copies the options array to properties in this class. The keys in the array correspond
     * to properties in this class.
     *
     * @param array<string, mixed> $options Properties to be copied to this class
     */
    public function __construct(array $options)
    {
        $this->alias = $options['alias'];
        $this->sourceAlias = $options['sourceAlias'];
        $this->targetAlias = $options['targetAlias'];
        $this->foreignKey = $options['foreignKey'];
        $this->strategy = $options['strategy'];
        $this->bindingKey = $options['bindingKey'];
        $this->finder = $options['finder'];
        $this->associationType = $options['associationType'];
        $this->sort = $options['sort'] ?? null;
    }

    /**
     * Returns a callable that can be used for injecting association results into a given
     * iterator. The options accepted by this method are the same as `Association::eagerLoader()`
     *
     * @param array<string, mixed> $options Same options as `Association::eagerLoader()`
     */
    public function buildEagerLoader(array $options): Closure
    {
        $options += $this->_defaultOptions();
        $resultMap = [];
        foreach ($this->batchKeys($options) as $keys) {
            $fetchQuery = $this->_buildQuery(['keys' => $keys] + $options);
            // Each key is only in one batch
            $resultMap += $this->_buildResultMap($fetchQuery, $options);
        }

        return $this->_resultInjector($fetchQuery, $resultMap, $options);
    }

    /**
     * Splits the keys by the `keyBatchSize` option, the number of key values in one query.
     *
     * SQL Server accepts 2100 parameters, and SQLite about 500 composite keys because it limits the depth of conditions.
     *
     * @param array<string, mixed> $options Same options as `Association::eagerLoader()`
     * @return non-empty-list<mixed>
     */
    private function batchKeys(array $options): array
    {
        $keys = $options['keys'] ?? null;
        if (!is_array($keys) || $keys === [] || !isset($options['keyBatchSize'])) {
            return [$keys];
        }

        $columns = count((array)reset($keys));

        return array_chunk($keys, max(1, intdiv($options['keyBatchSize'], $columns)), true);
    }

    /**
     * Returns the default options to use for the eagerLoader
     *
     * @return array<string, mixed>
     */
    protected function _defaultOptions(): array
    {
        return [
            'foreignKey' => $this->foreignKey,
            'conditions' => [],
            'strategy' => $this->strategy,
            'nestKey' => $this->alias,
            'sort' => $this->sort,
        ];
    }

    /**
     * Auxiliary function to construct a new Query object to return all the records
     * in the target table that are associated to those specified in $options from
     * the source table
     *
     * @param array<string, mixed> $options options accepted by eagerLoader()
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface|array>
     * @throws \InvalidArgumentException When a key is required for associations but not selected.
     */
    protected function _buildQuery(array $options): SelectQuery
    {
        $key = $this->_linkField($options);
        $filter = $options['keys'];
        $useSubquery = $options['strategy'] === Association::STRATEGY_SUBQUERY;
        $finder = $this->finder;
        $options['fields'] ??= [];

        $query = $finder();
        assert($query instanceof SelectQuery);
        if (isset($options['finder'])) {
            [$finderName, $opts] = $this->_extractFinder($options['finder']);
            $query = $query->find($finderName, ...$opts);
        }

        /** @var \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface|array> $selectQuery */
        $selectQuery = $options['query'];

        // Disable hydration for external queries when parent has DTO projection
        // The DTO's setFromArray() expects arrays, not entities
        $shouldHydrate = $selectQuery->isHydrationEnabled() && !$selectQuery->isDtoProjectionEnabled();

        $fetchQuery = $query
            ->select($options['fields'])
            ->where($options['conditions'])
            ->eagerLoaded(true)
            ->enableHydration($shouldHydrate)
            ->setConnectionRole($selectQuery->getConnectionRole());
        if ($selectQuery->isResultsCastingEnabled()) {
            $fetchQuery->enableResultsCasting();
        } else {
            $fetchQuery->disableResultsCasting();
        }

        if ($useSubquery) {
            $filter = $this->_buildSubquery($selectQuery);
            $fetchQuery = $this->_addFilteringJoin($fetchQuery, $key, $filter);
        } else {
            $fetchQuery = $this->_addFilteringCondition($fetchQuery, $key, $filter);
        }

        if (!empty($options['sort'])) {
            $fetchQuery->orderBy($options['sort']);
        }

        if (!empty($options['contain'])) {
            $fetchQuery->contain($options['contain']);
        }

        if (!empty($options['queryBuilder'])) {
            assert(is_callable($options['queryBuilder']));
            /** @var \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface|array> $fetchQuery */
            $fetchQuery = $options['queryBuilder']($fetchQuery);
        }

        $this->_assertFieldsPresent($fetchQuery, (array)$key);

        return $fetchQuery;
    }

    /**
     * Helper method to infer the requested finder and its options.
     *
     * Returns the inferred options from the finder $type.
     *
     * ### Examples:
     *
     * The following will call the finder 'translations' with the value of the finder as its options:
     * $query->contain(['Comments' => ['finder' => ['translations']]]);
     * $query->contain(['Comments' => ['finder' => ['translations' => []]]]);
     * $query->contain(['Comments' => ['finder' => ['translations' => ['locales' => ['en_US']]]]]);
     *
     * @param array|string $finderData The finder name or an array having the name as key
     * and options as value.
     */
    protected function _extractFinder(array|string $finderData): array
    {
        $finderData = (array)$finderData;

        if (is_numeric(key($finderData))) {
            return [current($finderData), []];
        }

        return [key($finderData), current($finderData)];
    }

    /**
     * Checks that the fetching query either has auto fields on or
     * has the foreignKey fields selected.
     * If the required fields are missing, automatically adds them to ensure
     * entities can be properly identified and loaded.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface|array> $fetchQuery The association fetching query
     * @param array<string> $key The foreign key fields to check
     * @throws \InvalidArgumentException
     */
    protected function _assertFieldsPresent(SelectQuery $fetchQuery, array $key): void
    {
        if ($fetchQuery->isAutoFieldsEnabled()) {
            return;
        }

        $select = $fetchQuery->aliasFields($fetchQuery->clause('select'));
        if (!$select) {
            return;
        }

        $missingFields = [];
        foreach ($key as $keyField) {
            if (!in_array($keyField, $select, true)) {
                $driver = $fetchQuery->getDriver();
                $quoted = $driver->quoteIdentifier($keyField);
                if (!in_array($quoted, $select, true)) {
                    $missingFields[] = $keyField;
                }
            }
        }

        // Automatically add missing primary key fields to the query
        if ($missingFields) {
            $fetchQuery->select($missingFields);
        }
    }

    /**
     * Appends any conditions required to load the relevant set of records in the
     * target table query given a filter key and some filtering values when the
     * filtering needs to be done using a subquery.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface|array> $query Target table's query
     * @param array<string>|string $key the fields that should be used for filtering
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface|array> $subquery The Subquery to use for filtering
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface|array>
     */
    protected function _addFilteringJoin(SelectQuery $query, array|string $key, SelectQuery $subquery): SelectQuery
    {
        $filter = [];
        $joinFields = [];
        $aliasedTable = $this->sourceAlias;
        $keyCount = count((array)$key);

        // When source and target use the same alias (self-referential associations
        // like a tree structure), the subquery join alias would collide with the
        // outer query's table alias, causing ambiguous column references.
        // Use a suffixed alias to avoid the collision.
        if ($aliasedTable === $this->targetAlias) {
            $aliasedTable = $this->sourceAlias . '_subquery';
        }

        foreach ($subquery->clause('select') as $aliasedField => $field) {
            if (is_int($aliasedField)) {
                $filter[] = $field;
                if (count($joinFields) < $keyCount) {
                    $joinFields[] = $this->_rewriteJoinIdentifier($query, $field, $aliasedTable);
                }
            } else {
                $filter[$aliasedField] = $field;
            }
        }
        $subquery->select($filter, true);

        if (is_array($key)) {
            $conditions = $this->_createTupleCondition($query, $key, $joinFields, '=');
        } else {
            $conditions = $query->expr([$key => $joinFields[0]]);
        }

        return $query->innerJoin(
            [$aliasedTable => $subquery],
            $conditions,
        );
    }

    /**
     * Rewrites a subquery field reference for use in the outer join condition.
     *
     * The subquery body must continue to reference its own internal table alias,
     * while the outer join condition must reference the alias assigned to the
     * derived table itself.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface|array> $query Target table's query
     * @param mixed $field The original selected field.
     * @param string $aliasedTable The alias assigned to the joined subquery.
     */
    protected function _rewriteJoinIdentifier(SelectQuery $query, mixed $field, string $aliasedTable): mixed
    {
        if (!is_string($field)) {
            return $field;
        }

        $identifier = $field;
        $selectAlias = null;
        if (preg_match('/^' . preg_quote($this->sourceAlias, '/') . '\.(.+)$/', $field, $matches)) {
            $selectAlias = $this->sourceAlias . '__' . $matches[1];
            $identifier = $aliasedTable . '.' . $selectAlias;
        }

        $driver = $query->getDriver();
        if (
            $selectAlias !== null &&
            !$driver->isAutoQuotingEnabled() &&
            $driver->newCompiler() instanceof PostgresCompiler
        ) {
            $identifier = $aliasedTable . '.' . $driver->quoteIdentifier($selectAlias);
        }

        return new IdentifierExpression($identifier);
    }

    /**
     * Appends any conditions required to load the relevant set of records in the
     * target table query given a filter key and some filtering values.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface|array> $query Target table's query
     * @param array<string>|string $key The fields that should be used for filtering
     * @param mixed $filter The value that should be used to match for $key
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface|array>
     */
    protected function _addFilteringCondition(SelectQuery $query, array|string $key, mixed $filter): SelectQuery
    {
        if (is_array($key)) {
            $conditions = $this->_createTupleCondition($query, $key, $filter, 'IN');
        } else {
            $conditions = [$key . ' IN' => $filter];
        }

        return $query->andWhere($conditions);
    }

    /**
     * Returns a TupleComparison object that can be used for matching all the fields
     * from $keys with the tuple values in $filter using the provided operator.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface|array> $query Target table's query
     * @param array<string> $keys the fields that should be used for filtering
     * @param mixed $filter the value that should be used to match for $key
     * @param string $operator The operator for comparing the tuples
     */
    protected function _createTupleCondition(
        SelectQuery $query,
        array $keys,
        mixed $filter,
        string $operator,
    ): TupleComparison {
        $types = [];
        $defaults = $query->getDefaultTypes();
        foreach ($keys as $k) {
            if (isset($defaults[$k])) {
                $types[] = $defaults[$k];
            }
        }

        return new TupleComparison($keys, $filter, $types, $operator);
    }

    /**
     * Generates a string used as a table field that contains the values upon
     * which the filter should be applied
     *
     * @param array<string, mixed> $options The options for getting the link field.
     * @return array<string>|string
     * @throws \Cake\Database\Exception\DatabaseException
     */
    protected function _linkField(array $options): array|string
    {
        $links = [];

        if ($options['foreignKey'] === false && $this->associationType === Association::ONE_TO_MANY) {
            $msg = 'Cannot have foreignKey = false for hasMany associations. ' .
                   'You must provide a foreignKey column.';
            throw new DatabaseException($msg);
        }

        $keys = in_array($this->associationType, [Association::ONE_TO_ONE, Association::ONE_TO_MANY], true) ?
            $this->foreignKey :
            $this->bindingKey;

        foreach ((array)$keys as $key) {
            $links[] = sprintf('%s.%s', $this->alias, $key);
        }

        if (count($links) === 1) {
            return $links[0];
        }

        return $links;
    }

    /**
     * Builds a query to be used as a condition for filtering records in the
     * target table, it is constructed by cloning the original query that was used
     * to load records in the source table.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface|array> $query the original query used to load source records
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface|array>
     */
    protected function _buildSubquery(SelectQuery $query): SelectQuery
    {
        $filterQuery = clone $query;
        $filterQuery->disableAutoFields();
        $filterQuery->mapReduce(null, null, true);
        $filterQuery->formatResults(null, true);
        $filterQuery->contain([], true);
        $filterQuery->setValueBinder(new ValueBinder());

        // Only remove limit and order when BOTH are missing or when order exists without limit
        // When limit exists with order, preserve both for proper subquery results
        $hasLimit = $filterQuery->clause('limit') !== null;
        $hasOrder = $filterQuery->clause('order') !== null;

        // Remove order if there's no limit to avoid SQL grouping errors
        // But preserve both when they exist together
        if (!$hasLimit) {
            $filterQuery->limit(null);
            $filterQuery->offset(null);
            if ($hasOrder) {
                $filterQuery->orderBy([], true);
            }
        }

        $driver = $filterQuery->getDriver();
        $useDistinct = !$filterQuery->clause('group')
            && $driver instanceof Mysql
            && $driver->isMariadb();
        $fields = $this->_subqueryFields($query, $useDistinct);
        $filterQuery->select($fields['select'], true);
        if ($useDistinct) {
            // DISTINCT deduplicates joined rows without triggering MariaDB's lateral GROUP BY optimization.
            $filterQuery->distinct();
        } else {
            $filterQuery->groupBy($fields['group']);
        }

        return $filterQuery;
    }

    /**
     * Calculate the fields that need to participate in a subquery.
     *
     * Normally this includes the binding key columns. If the subquery keeps an ORDER BY, whatever
     * it sorts on joins the GROUP BY too, and aliased columns additionally stay in the SELECT list
     * as they may be calculated or constant values needed to load the correct association data.
     *
     * When a HAVING clause is present the original SELECT aliases are preserved as
     * well, since HAVING may reference computed aliases that would otherwise be
     * dropped from the reduced subquery SELECT list.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface|array> $query The query to get fields from.
     * @param bool $includeOrderFields Whether ordered fields should be included in the SELECT list.
     * @return array<string, array> The list of fields for the subquery.
     */
    protected function _subqueryFields(SelectQuery $query, bool $includeOrderFields = false): array
    {
        $keys = (array)$this->bindingKey;

        if ($this->associationType === Association::MANY_TO_ONE) {
            $keys = (array)$this->foreignKey;
        }

        $fields = $query->aliasFields($keys, $this->sourceAlias);
        $group = array_values($fields);
        $fields = $group;

        $columns = $query->clause('select');
        // A query that groups already has a SELECT list valid for its own GROUP BY, so only the keys join it.
        $extendGroup = !$query->clause('group');

        /** @var \Cake\Database\Expression\QueryExpression|null $order */
        $order = $query->clause('order');
        // _buildSubquery() only keeps the ORDER BY when the query is limited.
        if ($order && $query->clause('limit') !== null) {
            // iterateParts() rebuilds the expression from the callback's return value, so each part
            // has to be handed back. Returning nothing would strip the ORDER BY from $query itself,
            // which is the caller's query, not a clone of it.
            $order->iterateParts(function (
                $direction,
                $field,
            ) use (
                &$fields,
                &$group,
                $columns,
                $includeOrderFields,
                $extendGroup,
            ) {
                // A numeric key carries its own column and must not be read as a SELECT offset.
                if (is_string($field) && isset($columns[$field])) {
                    $column = $columns[$field];
                    $fields[$field] = $column;
                } else {
                    $column = $this->orderColumn($field, $direction);
                }

                // Constant values such as `select(['score' => 100])` are not columns.
                if (!is_string($column) && !$column instanceof ExpressionInterface) {
                    return $direction;
                }

                $selectColumn = $column;
                // Auto-quoting may have already converted the order field to SQL. Keep that form
                // as an expression so aliasFields() does not quote it a second time.
                if (is_string($column) && $column !== '' && str_contains('`"[', $column[0])) {
                    $selectColumn = new QueryExpression($column);
                }
                if ($includeOrderFields && !in_array($selectColumn, $fields, true)) {
                    $fields[] = $selectColumn;
                }

                if ($extendGroup && !$this->isAggregate($column) && !in_array($column, $group, true)) {
                    $group[] = $column;
                }

                return $direction;
            });
        }

        $having = $query->clause('having');
        if ($having instanceof QueryExpression && $having->count() > 0) {
            $reserved = [];
            foreach ($keys as $k) {
                $reserved[strtolower(trim((string)$k, '`"[]'))] = true;
            }

            $havingSql = $having->sql(new ValueBinder());
            foreach ($columns as $alias => $column) {
                if (!is_string($alias) || isset($fields[$alias])) {
                    continue;
                }
                $cleanAlias = trim($alias, '`"[]');
                if (isset($reserved[strtolower($cleanAlias)])) {
                    continue;
                }
                if (preg_match('/\b' . preg_quote($cleanAlias, '/') . '\b/', $havingSql) !== 1) {
                    continue;
                }
                $fields[$alias] = $column;

                if ($extendGroup && !$this->isAggregate($column)) {
                    $group[] = $column;
                }
            }
        }

        return ['select' => $fields, 'group' => $group];
    }

    /**
     * Resolves the column an ORDER BY part sorts on, so it can join the subquery GROUP BY.
     *
     * Associative parts (`['Articles.title' => 'ASC']`) carry it as their key, orderByAsc()/
     * orderByDesc() and raw expressions in the value. Plain SQL fragments such as
     * `orderBy('Articles.title DESC')` cannot be told apart from their direction.
     *
     * @param mixed $field The key of the ORDER BY part.
     * @param mixed $direction The value of the ORDER BY part.
     * @return \Cake\Database\ExpressionInterface|string|null The column, or null if it cannot be resolved.
     */
    protected function orderColumn(mixed $field, mixed $direction): ExpressionInterface|string|null
    {
        if (is_string($field)) {
            return $field;
        }

        if ($direction instanceof FieldInterface) {
            $field = $direction->getField();

            return is_string($field) || $field instanceof ExpressionInterface ? $field : null;
        }

        if ($direction instanceof ExpressionInterface) {
            return $direction;
        }

        return null;
    }

    /**
     * Checks whether a column aggregates rows, in which case it must stay out of the GROUP BY.
     *
     * @param mixed $column The column to check.
     */
    protected function isAggregate(mixed $column): bool
    {
        if (!$column instanceof ExpressionInterface) {
            return false;
        }
        if ($column instanceof AggregateExpression) {
            return true;
        }

        $isAggregate = false;
        $column->traverse(function ($sub) use (&$isAggregate): void {
            if ($sub instanceof AggregateExpression) {
                $isAggregate = true;
            }
        });

        return $isAggregate;
    }

    /**
     * Builds an array containing the results from fetchQuery indexed by
     * the foreignKey value corresponding to this association.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface|array> $fetchQuery The query to get results from
     * @param array<string, mixed> $options The options passed to the eager loader
     * @return array<string, mixed>
     */
    protected function _buildResultMap(SelectQuery $fetchQuery, array $options): array
    {
        $resultMap = [];
        $singleResult = in_array($this->associationType, [Association::MANY_TO_ONE, Association::ONE_TO_ONE], true);
        $keys = in_array($this->associationType, [Association::ONE_TO_ONE, Association::ONE_TO_MANY], true) ?
            $this->foreignKey :
            $this->bindingKey;
        $key = (array)$keys;

        $preserveKeys = $fetchQuery->getOptions()['preserveKeys'] ?? false;

        foreach ($fetchQuery->all() as $i => $result) {
            $values = [];
            foreach ($key as $k) {
                $values[] = $result[$k];
            }

            if ($singleResult) {
                $resultMap[implode(';', $values)] = $result;
                continue;
            }

            if ($preserveKeys) {
                $resultMap[implode(';', $values)][$i] = $result;
                continue;
            }

            $resultMap[implode(';', $values)][] = $result;
        }

        return $resultMap;
    }

    /**
     * Returns a callable to be used for each row in a query result set
     * for injecting the eager loaded rows
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface|array> $fetchQuery the Query used to fetch results
     * @param array<string, mixed> $resultMap an array with the foreignKey as keys and
     * the corresponding target table results as value.
     * @param array<string, mixed> $options The options passed to the eagerLoader method
     */
    protected function _resultInjector(SelectQuery $fetchQuery, array $resultMap, array $options): Closure
    {
        $keys = $this->associationType === Association::MANY_TO_ONE ?
            $this->foreignKey :
            $this->bindingKey;

        $sourceKeys = [];
        foreach ((array)$keys as $key) {
            $f = $fetchQuery->aliasField($key, $this->sourceAlias);
            $sourceKeys[] = (string)key($f);
        }

        $nestKey = $options['nestKey'];
        if (count($sourceKeys) > 1) {
            return $this->_multiKeysInjector($resultMap, $sourceKeys, $nestKey);
        }

        $sourceKey = $sourceKeys[0];

        return function ($row) use ($resultMap, $sourceKey, $nestKey) {
            if (isset($row[$sourceKey], $resultMap[$row[$sourceKey]])) {
                $row[$nestKey] = $resultMap[$row[$sourceKey]];
            }

            return $row;
        };
    }

    /**
     * Returns a callable to be used for each row in a query result set
     * for injecting the eager loaded rows when the matching needs to
     * be done with multiple foreign keys
     *
     * @param array<string, mixed> $resultMap A keyed arrays containing the target table
     * @param array<string> $sourceKeys An array with aliased keys to match
     * @param string $nestKey The key under which results should be nested
     */
    protected function _multiKeysInjector(array $resultMap, array $sourceKeys, string $nestKey): Closure
    {
        return function ($row) use ($resultMap, $sourceKeys, $nestKey) {
            $values = [];
            foreach ($sourceKeys as $key) {
                $values[] = $row[$key];
            }

            $key = implode(';', $values);
            if (isset($resultMap[$key])) {
                $row[$nestKey] = $resultMap[$key];
            }

            return $row;
        };
    }
}
