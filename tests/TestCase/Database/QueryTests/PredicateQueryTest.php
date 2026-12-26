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
 * @since         6.0.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Database\QueryTests;

use Cake\Database\ValueBinder;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function Cake\Database\Expression\{
    allOf,
    anyOf,
    between,
    equals,
    expr,
    func,
    greaterThan,
    identifier,
    in,
    lessThan,
    like,
    not,
    notIn
};

/**
 * Exercises predicates through query compilation, execution, and ORM schema types.
 */
class PredicateQueryTest extends TestCase
{
    /**
     * Records used for select and mutation queries.
     *
     * @var array<string>
     */
    protected array $fixtures = ['core.Articles'];

    /**
     * Supplies both supported identifier quoting modes.
     *
     * @return array<string, array{bool}>
     */
    public static function quotingProvider(): array
    {
        return ['unquoted' => [false], 'quoted' => [true]];
    }

    /**
     * Checks SQL-shaped values remain data and identifier operands reference columns in either quoting mode.
     *
     * @param bool $quote Whether to quote identifiers.
     */
    #[DataProvider('quotingProvider')]
    public function testBindingAndQuoting(bool $quote): void
    {
        $connection = ConnectionManager::get('test');
        $driver = $connection->getDriver();
        $previous = $driver->isAutoQuotingEnabled();
        $driver->enableAutoQuoting($quote);
        try {
            $input = "First Article' OR 1=1 --";
            $query = $connection->selectQuery()
                ->select('id')
                ->from('articles')
                ->where(['title' => equals($input)]);
            $this->assertStringNotContainsString($input, $query->sql());
            $this->assertSame([], $query->execute()->fetchAll('assoc'));
            $this->assertSame([], (clone $query)->execute()->fetchAll('assoc'));

            $query = $connection->selectQuery()
                ->select('id')
                ->from('articles')
                ->where(['id' => between(1, 2, 'integer')])
                ->orderByAsc('id');
            $this->assertSame([1, 2], array_map('intval', array_column($query->execute()->fetchAll('assoc'), 'id')));

            $query = $this->getTableLocator()
                ->get('Articles')
                ->find()
                ->select(['id'])
                ->where(['Articles.id' => equals(identifier('Articles.author_id'))]);
            $this->assertSame([1], $query->all()->extract('id')->toList());
            $this->assertSame([], $query->getValueBinder()->bindings());
        } finally {
            $driver->enableAutoQuoting($previous);
        }
    }

    /**
     * Checks a subquery can be reused in a membership predicate.
     */
    public function testMembershipSubquery(): void
    {
        $connection = ConnectionManager::get('test');
        $subquery = $connection->selectQuery()
            ->select('id')
            ->from('articles')
            ->where(['id' => greaterThan(1)]);
        $predicate = in($subquery);
        $query = $connection->selectQuery()
            ->select('id')
            ->from('articles')
            ->where(['id' => $predicate])
            ->orderByAsc('id');
        $this->assertSame([2, 3], array_map('intval', array_column($query->execute()->fetchAll('assoc'), 'id')));
        $this->assertSame($query->sql(), (clone $query)->sql());
    }

    /**
     * Checks grouped membership subqueries and nested disjunctions execute in both quoting modes.
     *
     * @param bool $quote Whether to quote identifiers.
     */
    #[DataProvider('quotingProvider')]
    public function testCompositePredicates(bool $quote): void
    {
        $connection = ConnectionManager::get('test');
        $driver = $connection->getDriver();
        $previous = $driver->isAutoQuotingEnabled();
        $driver->enableAutoQuoting($quote);
        try {
            $excluded = $connection->selectQuery()
                ->select('id')
                ->from('articles')
                ->where(['id' => lessThan(2)]);
            $included = $connection->selectQuery()
                ->select('id')
                ->from('articles')
                ->where(['id' => lessThan(3)]);
            $articles = $this->getTableLocator()->get('Articles');
            $query = $articles->find()
                ->select(['id'])
                ->where([
                    'Articles.id' => allOf(notIn($excluded), in($included)),
                ]);
            $this->assertSame([2], $query->all()->extract('id')->toList());
            $this->assertSame([2], (clone $query)->all()->extract('id')->toList());

            $query = $articles->find()
                ->select(['id'])
                ->where([
                    'Articles.id' => anyOf(allOf(greaterThan(1), lessThan(3)), equals(3)),
                    'Articles.author_id' => equals(1),
                ]);
            $this->assertSame([3], $query->all()->extract('id')->toList());
            $this->assertSame(
                ['integer', 'integer', 'integer', 'integer'],
                array_column($query->getValueBinder()->bindings(), 'type'),
            );
        } finally {
            $driver->enableAutoQuoting($previous);
        }
    }

    /**
     * Checks negated groups execute with either identifier quoting mode.
     *
     * @param bool $quote Whether to quote identifiers.
     */
    #[DataProvider('quotingProvider')]
    public function testNegatedGroups(bool $quote): void
    {
        $connection = ConnectionManager::get('test');
        $driver = $connection->getDriver();
        $previous = $driver->isAutoQuotingEnabled();
        $driver->enableAutoQuoting($quote);
        try {
            $articles = $this->getTableLocator()->get('Articles');
            $query = $articles->find()
                ->select(['id'])
                ->where([
                    'Articles.id' => not(anyOf(lessThan(2), greaterThan(2))),
                ]);
            $this->assertSame([2], $query->all()->extract('id')->toList());
        } finally {
            $driver->enableAutoQuoting($previous);
        }
    }

    /**
     * Checks standalone CASE forms, branch order, and NULL fallbacks with either identifier quoting mode.
     *
     * @param bool $quote Whether to quote identifiers.
     */
    #[DataProvider('quotingProvider')]
    public function testCaseStatementExpressions(bool $quote): void
    {
        $driver = ConnectionManager::get('test')->getDriver();
        $previous = $driver->isAutoQuotingEnabled();
        $driver->enableAutoQuoting($quote);
        try {
            $query = $this->getTableLocator()->get('Articles')->find();
            $query->select([
                'id',
                'simple' => expr()->case(identifier('Articles.id'))
                    ->when(1, 'integer')
                    ->then('first')
                    ->when(2, 'integer')
                    ->then('second'),
                'searched' => expr()->case()
                    ->when(['Articles.id' => allOf(greaterThan(1, 'integer'), lessThan(3, 'integer'))])
                    ->then('second')
                    ->when(['Articles.id' => greaterThan(1, 'integer')])
                    ->then('later')
                    ->else('first'),
            ])->orderByAsc('Articles.id');

            $results = $query->all();
            $this->assertSame(['first', 'second', null], $results->extract('simple')->toList());
            $this->assertSame(['first', 'second', 'later'], $results->extract('searched')->toList());
        } finally {
            $driver->enableAutoQuoting($previous);
        }
    }

    /**
     * Checks query filters work in aggregate, having, join, and CASE contexts.
     */
    public function testConditionConsumers(): void
    {
        $connection = ConnectionManager::get('test');
        $query = $connection->selectQuery();
        $case = expr()->case()
            ->when(['a.id' => greaterThan(1)])
            ->then(1)
            ->else(0);
        $query->select(['id' => 'a.id', 'selected' => $case])
            ->from(['a' => 'articles'])
            ->innerJoin(['b' => 'articles'], ['b.id' => equals(identifier('a.id'))])
            ->where(['a.title' => like('%Article')])
            ->orderByAsc('a.id');
        $this->assertCount(3, $query->execute()->fetchAll('assoc'));

        $query = $connection->selectQuery();
        $query->select(['author_id', 'total' => func()->count('*')])
            ->from('articles')
            ->groupBy('author_id')
            ->having(['COUNT(*)' => greaterThan(1, 'integer')]);
        $this->assertCount(1, $query->execute()->fetchAll('assoc'));

        $filter = func()->count('*')->filter(['id' => greaterThan(1)]);
        $binder = new ValueBinder();
        $this->assertStringContainsString('FILTER (WHERE id > :c0)', $filter->sql($binder));
    }

    /**
     * Checks ORM field types and predicate-based update and delete filters.
     */
    public function testOrmTypesAndMutationFilters(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $query = $articles->find()->where(['Articles.id' => between(1, 2)]);
        $this->assertCount(2, $query->all());
        $bindings = $query->getValueBinder()->bindings();
        $this->assertSame(['integer', 'integer'], array_column($bindings, 'type'));

        $connection = ConnectionManager::get('test');
        $updated = $connection->updateQuery()
            ->update('articles')
            ->set(['title' => 'Updated'])
            ->where(['id' => equals(1, 'integer')])
            ->execute();
        $this->assertSame(1, $updated->rowCount());
        $deleted = $connection->deleteQuery()
            ->delete('articles')
            ->where(['id' => greaterThan(2, 'integer')])
            ->execute();
        $this->assertSame(1, $deleted->rowCount());
    }
}
