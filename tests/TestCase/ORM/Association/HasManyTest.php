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
namespace Cake\Test\TestCase\ORM\Association;

use Cake\Database\Connection;
use Cake\Database\Driver\Postgres;
use Cake\Database\Driver\Sqlite;
use Cake\Database\Driver\Sqlserver;
use Cake\Database\Expression\OrderByExpression;
use Cake\Database\Expression\OrderClauseExpression;
use Cake\Database\Expression\QueryExpression;
use Cake\Database\Expression\TupleComparison;
use Cake\Database\ExpressionInterface;
use Cake\Database\TypeMap;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\ResultSetInterface;
use Cake\Log\Log;
use Cake\ORM\Association;
use Cake\ORM\Association\HasMany;
use Cake\ORM\Entity;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\ResultSet;
use Cake\ORM\Table;
use Cake\TestSuite\TestCase;
use Closure;
use InvalidArgumentException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;

use function Cake\Database\Expression\greaterThan;
use function Cake\Database\Expression\greaterThanOrEquals;
use function Cake\Database\Expression\in;
use function Cake\Database\Expression\notEquals;
use function Cake\I18n\__;

/**
 * Tests HasMany class
 */
class HasManyTest extends TestCase
{
    /**
     * Fixtures
     *
     * @var array<string>
     */
    protected array $fixtures = [
        'core.Categories',
        'core.Comments',
        'core.Articles',
        'core.Tags',
        'core.Authors',
        'core.Users',
        'core.ArticlesTags',
    ];

    /**
     * @var \Cake\ORM\Table
     */
    protected $author;

    /**
     * @var \Cake\ORM\Table&\Mockery\MockInterface
     */
    protected $article;

    /**
     * @var \Cake\Database\TypeMap
     */
    protected $articlesTypeMap;

    /**
     * @var bool
     */
    protected $autoQuote;

    /**
     * Set up
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setAppNamespace('TestApp');

        $this->author = $this->getTableLocator()->get('Authors', [
            'schema' => [
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                '_constraints' => [
                    'primary' => ['type' => 'primary', 'columns' => ['id']],
                ],
            ],
        ]);
        $connection = ConnectionManager::get('test');
        $article = new Table([
            'alias' => 'Articles',
            'table' => 'articles',
            'connection' => $connection,
        ]);
        $article->setSchema([
            'id' => ['type' => 'integer'],
            'title' => ['type' => 'string'],
            'author_id' => ['type' => 'integer'],
            '_constraints' => [
                'primary' => ['type' => 'primary', 'columns' => ['id']],
            ],
        ]);
        $this->article = Mockery::mock($article)->makePartial();

        $this->articlesTypeMap = new TypeMap([
            'Articles.id' => 'integer',
            'id' => 'integer',
            'Articles.title' => 'string',
            'title' => 'string',
            'Articles.author_id' => 'integer',
            'author_id' => 'integer',
            'Articles__id' => 'integer',
            'Articles__title' => 'string',
            'Articles__author_id' => 'integer',
        ]);
        $this->autoQuote = $connection->getDriver()->isAutoQuotingEnabled();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        ConnectionManager::drop('test_read_write');
        Log::drop('queries');
        // Clear the table locator to avoid state leaking to next tests
        $this->getTableLocator()->clear();
    }

    /**
     * Tests that foreignKey() returns the correct configured value
     */
    public function testSetForeignKey(): void
    {
        $assoc = new HasMany('Articles', $this->author);
        $this->assertSame('author_id', $assoc->getForeignKey());
        $this->assertSame($assoc, $assoc->setForeignKey('another_key'));
        $this->assertSame('another_key', $assoc->getForeignKey());
    }

    /**
     * Test that foreignKey generation ignores database names in target table.
     */
    public function testForeignKeyIgnoreDatabaseName(): void
    {
        $this->author->setTable('schema.authors');
        $assoc = new HasMany('Articles', $this->author);
        $this->assertSame('author_id', $assoc->getForeignKey());
    }

    /**
     * Tests that the association reports it can be joined
     */
    public function testCanBeJoined(): void
    {
        $assoc = new HasMany('Test', $this->author);
        $this->assertFalse($assoc->canBeJoined());
    }

    /**
     * Tests setSort() method
     */
    public function testSetSort(): void
    {
        $assoc = new HasMany('Test', $this->author);
        $this->assertNull($assoc->getSort());

        $assoc->setSort('id ASC');
        $this->assertSame('id ASC', $assoc->getSort());

        $assoc->setSort(['id' => 'ASC']);
        $this->assertSame(['id' => 'ASC'], $assoc->getSort());

        $closure = function (): array {
            return ['id' => 'ASC'];
        };
        $assoc->setSort($closure);
        $this->assertSame($closure, $assoc->getSort());

        $expression = new OrderClauseExpression('id', 'ASC');
        $assoc->setSort($expression);
        $this->assertSame($expression, $assoc->getSort());
    }

    /**
     * Tests that sorting works using the accepted types for `setSort()`.
     */
    public function testSorting(): void
    {
        $authors = $this->getTableLocator()->get('Authors');
        $assoc = $authors->Articles;

        $field = 'Articles.id';
        $driver = $authors->getConnection()->getDriver();
        if ($driver->isAutoQuotingEnabled()) {
            $field = $driver->quoteIdentifier($field);
        }

        $assoc->setSort("{$field} DESC");
        $result = $authors->get(1, ...['contain' => 'Articles']);
        $this->assertSame([3, 1], array_column($result['articles'], 'id'));

        $assoc->setSort(['Articles.id' => 'DESC']);
        $result = $authors->get(1, ...['contain' => 'Articles']);
        $this->assertSame([3, 1], array_column($result['articles'], 'id'));

        $assoc->setSort(function (): array {
            return ['Articles.id' => 'DESC'];
        });
        $result = $authors->get(1, ...['contain' => 'Articles']);
        $this->assertSame([3, 1], array_column($result['articles'], 'id'));

        $assoc->setSort(new OrderClauseExpression('Articles.id', 'DESC'));
        $result = $authors->get(1, ...['contain' => 'Articles']);
        $this->assertSame([3, 1], array_column($result['articles'], 'id'));
    }

    /**
     * Tests requiresKeys() method
     */
    public function testRequiresKeys(): void
    {
        $assoc = new HasMany('Test', $this->author);
        // Default strategy is now subquery, which doesn't require keys
        $this->assertFalse($assoc->requiresKeys());

        $assoc->setStrategy(HasMany::STRATEGY_SELECT);
        $this->assertTrue($assoc->requiresKeys());

        $assoc->setStrategy(HasMany::STRATEGY_SUBQUERY);
        $this->assertFalse($assoc->requiresKeys());
    }

    /**
     * Tests that HasMany can't use the join strategy
     */
    public function testStrategyFailure(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid strategy `join` was provided');
        $assoc = new HasMany('Test', $this->author);
        $assoc->setStrategy(HasMany::STRATEGY_JOIN);
    }

    /**
     * Test the eager loader method with no extra options
     */
    public function testEagerLoader(): void
    {
        $config = [
            'targetTable' => $this->article,
            'strategy' => 'select',
        ];
        $association = new HasMany('Articles', $this->author, $config);
        $query = $this->article->selectQuery();
        $this->article->shouldReceive('find')->andReturn($query);
        $keys = [1, 2, 3, 4];

        $callable = $association->eagerLoader(compact('keys', 'query'));
        $row = ['Authors__id' => 1];

        $result = $callable($row);
        $this->assertArrayHasKey('Articles', $result);
        $this->assertSame($row['Authors__id'], $result['Articles'][0]->author_id);
        $this->assertSame($row['Authors__id'], $result['Articles'][1]->author_id);

        $row = ['Authors__id' => 2];
        $result = $callable($row);
        $this->assertArrayNotHasKey('Articles', $result);

        $row = ['Authors__id' => 3];
        $result = $callable($row);
        $this->assertArrayHasKey('Articles', $result);
        $this->assertSame($row['Authors__id'], $result['Articles'][0]->author_id);

        $row = ['Authors__id' => 4];
        $result = $callable($row);
        $this->assertArrayNotHasKey('Articles', $result);
    }

    /**
     * Test the eager loader method with default query clauses
     */
    public function testEagerLoaderWithDefaults(): void
    {
        $config = [
            'targetTable' => $this->article,
            'conditions' => ['Articles.published' => 'Y'],
            'sort' => ['id' => 'ASC'],
            'strategy' => 'select',
        ];
        $association = new HasMany('Articles', $this->author, $config);
        $keys = [1, 2, 3, 4];

        $query = $this->article->selectQuery();
        $this->article->shouldReceive('find')->andReturn($query);

        $association->eagerLoader(compact('keys', 'query'));

        $expected = new QueryExpression(
            ['Articles.published' => 'Y', 'Articles.author_id' => in($keys)],
            $this->articlesTypeMap,
        );
        $this->assertWhereClause($expected, $query);

        $expected = new OrderByExpression(['id' => 'ASC']);
        $this->assertOrderClause($expected, $query);
    }

    /**
     * Test that subquery joins quote PostgreSQL select aliases when auto quoting is disabled.
     */
    public function testSubqueryEagerLoaderQuotesPostgresSelectAliasInJoin(): void
    {
        $driver = new class(['quoteIdentifiers' => false]) extends Postgres {
            public function enabled(): bool
            {
                return true;
            }
        };
        $connection = new Connection(['driver' => $driver]);
        $this->author->setConnection($connection);
        $this->article->shouldReceive('getConnection')->andReturn($connection);

        $config = [
            'targetTable' => $this->article,
            'strategy' => Association::STRATEGY_SUBQUERY,
        ];
        $association = new HasMany('Articles', $this->author, $config);

        $query = $this->author->selectQuery();
        $fetchQuery = new class($this->article) extends SelectQuery {
            public function all(): ResultSetInterface
            {
                return new ResultSet([]);
            }
        };
        $this->article
            ->shouldReceive('find')
            ->with('all')
            ->andReturn($fetchQuery);

        $association->eagerLoader(['keys' => [], 'query' => $query]);
        $sql = $fetchQuery->sql();

        $this->assertStringContainsString('AS "Authors__id"', $sql);
        $this->assertStringContainsString('Authors."Authors__id"', $sql);
        $this->assertStringNotContainsString('Authors.Authors__id', $sql);
    }

    /**
     * Test the eager loader method with overridden query clauses
     */
    public function testEagerLoaderWithOverrides(): void
    {
        $config = [
            'targetTable' => $this->article,
            'conditions' => ['Articles.published' => 'Y'],
            'sort' => ['id' => 'ASC'],
            'strategy' => 'select',
        ];
        $this->article->hasMany('Comments', ['strategy' => 'select']);

        $association = new HasMany('Articles', $this->author, $config);
        $keys = [1, 2, 3, 4];

        /** @var \Cake\ORM\Query\SelectQuery $query */
        $query = $this->article->query();
        $query->addDefaultTypes($this->article);

        $this->article->shouldReceive('find')->andReturn($query);

        $association->eagerLoader([
            'conditions' => ['Articles.id' => notEquals(3)],
            'sort' => ['title' => 'DESC'],
            'fields' => ['id', 'title', 'author_id'],
            'contain' => ['Comments' => ['fields' => ['comment', 'article_id']]],
            'keys' => $keys,
            'query' => $query,
        ]);
        $expected = [
            'Articles__id' => 'Articles.id',
            'Articles__title' => 'Articles.title',
            'Articles__author_id' => 'Articles.author_id',
        ];
        $this->assertSelectClause($expected, $query);

        $expected = new QueryExpression(
            [
                'Articles.published' => 'Y',
                'Articles.id' => notEquals(3),
                'Articles.author_id' => in($keys),
            ],
            $query->getTypeMap(),
        );
        $this->assertWhereClause($expected, $query);

        $expected = new OrderByExpression(['title' => 'DESC']);
        $this->assertOrderClause($expected, $query);
        $this->assertArrayHasKey('Comments', $query->getContain());
    }

    /**
     * Test that failing to add the foreignKey to the list of fields will throw an
     * exception
     */
    public function testEagerLoaderFieldsException(): void
    {
        // This test now verifies that missing foreign keys are automatically added
        // instead of throwing an exception
        $config = [
            'targetTable' => $this->article,
            'strategy' => 'select',
        ];
        $association = new HasMany('Articles', $this->author, $config);
        $keys = [1, 2, 3, 4];

        // Create a query to be used as sourceQuery
        $sourceQuery = $this->article->selectQuery();

        // Setup the mock to track what happens
        $queriesReturned = [];
        $this->article
            ->shouldReceive('find')
            ->once()
            ->with('all')
            ->andReturnUsing(function () use (&$queriesReturned) {
                // Preserve the current auto-quoting state (might be affected by other tests)
                $query = $this->article->selectQuery();
                $query->enableAutoFields(false);
                $queriesReturned[] = $query;

                return $query;
            });

        $loader = $association->eagerLoader([
            'fields' => ['id', 'title'],
            'keys' => $keys,
            'query' => $sourceQuery,
        ]);

        // Verify that the loader was created successfully
        $this->assertIsCallable($loader);

        // Verify that find was called and a query was returned
        $this->assertCount(1, $queriesReturned, 'Find should have been called once');

        // Check the query that was actually modified by the loader
        $fetchQuery = $queriesReturned[0];
        $select = $fetchQuery->clause('select');

        // The foreign key should be in the select clause
        // Handle both quoted and non-quoted identifiers
        $hasAuthorId = false;
        foreach ($select as $key => $field) {
            // Check if the field contains author_id (handles both quoted and non-quoted)
            if (
                str_contains((string)$field, 'author_id')
                || str_contains((string)$key, 'author_id')
            ) {
                $hasAuthorId = true;
                break;
            }
        }

        $this->assertTrue(
            $hasAuthorId,
            'Foreign key author_id should be added. Select clause: ' . json_encode($select),
        );
    }

    /**
     * Tests that eager loader accepts a queryBuilder option
     */
    public function testEagerLoaderWithQueryBuilder(): void
    {
        $config = [
            'targetTable' => $this->article,
            'strategy' => 'select',
        ];
        $association = new HasMany('Articles', $this->author, $config);
        $keys = [1, 2, 3, 4];

        /** @var \Cake\ORM\Query\SelectQuery $query */
        $query = $this->article->query();
        $this->article
            ->shouldReceive('find')
            ->with('all')
            ->andReturn($query);

        $queryBuilder = function ($query) {
            return $query->select(['author_id'])->join('comments')->where(['comments.id' => 1]);
        };
        $association->eagerLoader(compact('keys', 'query', 'queryBuilder'));

        $expected = [
            'Articles__author_id' => 'Articles.author_id',
        ];
        $this->assertSelectClause($expected, $query);

        $expected = [
            [
                'type' => 'INNER',
                'alias' => null,
                'table' => 'comments',
                'conditions' => new QueryExpression([], $query->getTypeMap()),
            ],
        ];
        $this->assertJoin($expected, $query);

        $expected = new QueryExpression(
            [
                'Articles.author_id' => in($keys),
                'comments.id' => 1,
            ],
            $query->getTypeMap(),
        );
        $this->assertWhereClause($expected, $query);
    }

    /**
     * Test the eager loader method with no extra options
     */
    public function testEagerLoaderMultipleKeys(): void
    {
        $config = [
            'targetTable' => $this->article,
            'strategy' => 'select',
            'foreignKey' => ['author_id', 'site_id'],
        ];

        $this->author->setPrimaryKey(['id', 'site_id']);
        $association = new HasMany('Articles', $this->author, $config);
        $keys = [[1, 10], [2, 20], [3, 30], [4, 40]];
        $results = new ResultSet([
            ['id' => 1, 'title' => 'article 1', 'author_id' => 2, 'site_id' => 10],
            ['id' => 2, 'title' => 'article 2', 'author_id' => 1, 'site_id' => 20],
        ]);
        $tuple = new TupleComparison(
            ['Articles.author_id', 'Articles.site_id'],
            $keys,
            ['integer'],
            'IN',
        );
        $query = new class($this->article, $results, $tuple) extends SelectQuery {
            public bool $andWhereCalled = false;

            public function __construct(
                Table $table,
                protected ResultSet $resultSet,
                protected TupleComparison $expectedTuple,
            ) {
                parent::__construct($table);
            }

            public function andWhere(
                ExpressionInterface|Closure|array|string $conditions,
                array $types = [],
            ): static {
                if ($conditions == $this->expectedTuple) {
                    $this->andWhereCalled = true;
                }

                return $this;
            }

            public function all(): ResultSetInterface
            {
                return $this->resultSet;
            }
        };
        $this->article
            ->shouldReceive('find')
            ->with('all')
            ->andReturn($query);

        $callable = $association->eagerLoader(compact('keys', 'query'));
        $this->assertTrue($query->andWhereCalled);
        $row = ['Authors__id' => 2, 'Authors__site_id' => 10, 'username' => 'author 1'];
        $result = $callable($row);
        $row['Articles'] = [
            ['id' => 1, 'title' => 'article 1', 'author_id' => 2, 'site_id' => 10],
        ];
        $this->assertEquals($row, $result);

        $row = ['Authors__id' => 1, 'username' => 'author 2', 'Authors__site_id' => 20];
        $result = $callable($row);
        $row['Articles'] = [
            ['id' => 2, 'title' => 'article 2', 'author_id' => 1, 'site_id' => 20],
        ];
        $this->assertEquals($row, $result);
    }

    /**
     * Test that not selecting join keys fails with an error
     */
    public function testEagerloaderNoForeignKeys(): void
    {
        $authors = $this->getTableLocator()->get('Authors');
        // Use select strategy explicitly to test that it throws when foreign key is missing
        $authors->Articles->setStrategy(Association::STRATEGY_SELECT);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unable to load `Articles` association. Ensure foreign key in `Authors`');
        $query = $authors->find()
            ->select(['Authors.name'])
            ->where(['Authors.id' => 1])
            ->contain('Articles');
        $query->first();
    }

    /**
     * Test cascading deletes.
     */
    public function testCascadeDelete(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $config = [
            'dependent' => true,
            'targetTable' => $articles,
            'conditions' => ['Articles.published' => 'Y'],
        ];
        $association = new HasMany('Articles', $this->author, $config);

        $entity = new Entity(['id' => 1, 'name' => 'PHP']);
        $this->assertTrue($association->cascadeDelete($entity));

        $published = $articles->find('published')
            ->where([
                'published' => 'Y',
                'author_id' => 1,
            ]);
        $this->assertCount(0, $published->all());
    }

    /**
     * Test cascading deletes with a finder
     */
    public function testCascadeDeleteFinder(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $config = [
            'dependent' => true,
            'targetTable' => $articles,
            'finder' => 'published',
        ];
        // Exclude one record from the association finder
        $articles->updateAll(
            ['published' => 'N'],
            ['author_id' => 1, 'title' => 'First Article'],
        );
        $association = new HasMany('Articles', $this->author, $config);

        $entity = new Entity(['id' => 1, 'name' => 'PHP']);
        $this->assertTrue($association->cascadeDelete($entity));

        $published = $articles->find('published')->where(['author_id' => 1]);
        $this->assertCount(0, $published->all(), 'Associated records should be removed');

        $all = $articles->find()->where(['author_id' => 1]);
        $this->assertCount(1, $all->all(), 'Record not in association finder should remain');
    }

    /**
     * Test cascading delete with has many.
     */
    public function testCascadeDeleteCallbacks(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $config = [
            'dependent' => true,
            'targetTable' => $articles,
            'conditions' => ['Articles.published' => 'Y'],
            'cascadeCallbacks' => true,
        ];
        $association = new HasMany('Articles', $this->author, $config);

        $author = new Entity(['id' => 1, 'name' => 'mark']);
        $this->assertTrue($association->cascadeDelete($author));

        $query = $articles->find()->where(['author_id' => 1]);
        $this->assertSame(0, $query->count(), 'Cleared related rows');

        $query = $articles->find()->where(['author_id' => 3]);
        $this->assertSame(1, $query->count(), 'other records left behind');
    }

    /**
     * Test cascading delete with a rule preventing deletion
     */
    public function testCascadeDeleteCallbacksRuleFailure(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $config = [
            'dependent' => true,
            'targetTable' => $articles,
            'cascadeCallbacks' => true,
        ];
        $association = new HasMany('Articles', $this->author, $config);
        $articles = $association->getTarget();
        $articles->getEventManager()->on('Model.buildRules', function ($event, $rules): void {
            $rules->addDelete(function (): bool {
                return false;
            });
        });

        $author = new Entity(['id' => 1, 'name' => 'mark']);
        $this->assertFalse($association->cascadeDelete($author));
        $matching = $articles->find()
            ->where(['Articles.author_id' => $author->id])
            ->all();
        $this->assertGreaterThan(0, count($matching));
    }

    /**
     * Test that saveAssociated() ignores non entity values.
     */
    public function testSaveAssociatedOnlyEntities(): void
    {
        $spy = Mockery::spy(Table::class);
        $config = [
            'targetTable' => $spy,
        ];

        $entity = new Entity([
            'username' => 'Mark',
            'email' => 'mark@example.com',
            'articles' => [
                ['title' => 'First Post'],
                new Entity(['title' => 'Second Post']),
            ],
        ]);

        $association = new HasMany('Articles', $this->author, $config);
        $result = $association->saveAssociated($entity);
        $this->assertSame($result, $entity);

        $spy->shouldNotHaveReceived('saveAssociated');
    }

    /**
     * Tests that property is being set using the constructor options.
     */
    public function testPropertyOption(): void
    {
        $config = ['propertyName' => 'thing_placeholder'];
        $association = new HasMany('Authors', $this->getTableLocator()->get('Authors'), $config);
        $this->assertSame('thing_placeholder', $association->getProperty());
    }

    /**
     * Tests propertyName is used during marshalling and validation
     */
    public function testPropertyOptionMarshalAndValidation(): void
    {
        $authors = $this->getTableLocator()->get('Authors');
        $authors->Articles->setProperty('blogs');
        $authors->getValidator()
            ->requirePresence('blogs', true, 'blogs must be set');

        $data = [
            'name' => 'corey',
        ];
        $author = $authors->newEntity($data);
        $this->assertEmpty($author->blogs, 'No blogs set');
        $this->assertTrue($author->hasErrors(), 'Should have validation errors');
        $this->assertArrayHasKey('blogs', $author->getErrors());
    }

    /**
     * Test that plugin names are omitted from property()
     */
    public function testPropertyNoPlugin(): void
    {
        $config = [
            'targetTable' => $this->article,
        ];
        $association = new HasMany('Contacts.Addresses', $this->author, $config);
        $this->assertSame('addresses', $association->getProperty());
    }

    /**
     * Test that the ValueBinder is reset when using strategy = Association::STRATEGY_SUBQUERY
     */
    public function testValueBinderUpdateOnSubQueryStrategy(): void
    {
        $Authors = $this->getTableLocator()->get('Authors');
        $Authors->Articles->setStrategy(Association::STRATEGY_SUBQUERY);

        $query = $Authors->find();
        $authorsAndArticles = $query->select([
            'id',
            'slug' => $query->func()
                ->concat([
                    '---',
                    'name' => 'identifier',
                ]),
        ])
            ->contain('Articles')
            ->where(['name' => 'mariano'])
            ->first();

        $this->assertCount(2, $authorsAndArticles->get('articles'));
    }

    /**
     * Tests using subquery strategy when parent query
     * that contains limit without order.
     */
    public function testSubqueryWithLimit(): void
    {
        $Authors = $this->getTableLocator()->get('Authors');
        $Authors->Articles->setStrategy(Association::STRATEGY_SUBQUERY);

        $query = $Authors->find();
        $result = $query->contain('Articles')
            ->first();

        if (in_array($result->name, ['mariano', 'larry'])) {
            $this->assertNotEmpty($result->articles);
        } else {
            $this->assertEmpty($result->articles);
        }
    }

    /**
     * Tests using subquery strategy when parent query
     * that contains limit with order.
     */
    public function testSubqueryWithLimitAndOrder(): void
    {
        $this->skipIf(
            ConnectionManager::get('test')->getDriver() instanceof Sqlserver,
            'Sql Server does not support ORDER BY on field not in GROUP BY',
        );

        $Authors = $this->getTableLocator()->get('Authors');
        $Authors->Articles->setStrategy(Association::STRATEGY_SUBQUERY);

        $query = $Authors->find();
        $result = $query->contain('Articles')
            ->orderBy(['name' => 'ASC'])
            ->limit(2)
            ->toArray();

        $this->assertCount(0, $result[0]->articles);
        $this->assertCount(1, $result[1]->articles);
    }

    /**
     * Subquery strategy when a HAVING-referenced select alias would collide
     * with the binding key column name. The collision must be avoided to
     * prevent "Duplicate column name" errors in the generated subquery.
     */
    public function testSubqueryWithHavingAliasCollidingWithBindingKey(): void
    {
        $Authors = $this->getTableLocator()->get('Authors');
        $Authors->Articles->setStrategy(Association::STRATEGY_SUBQUERY);

        // Alias 'id' collides with the binding key column name. The collision
        // guard must skip preserving the alias in the generated subquery to
        // avoid producing a duplicate 'id' column.
        $query = $Authors->find();
        $result = $query->select([
            'Authors.id',
            'id' => $query->func()->concat(['x'], ['string']),
            'cnt' => $query->func()->count($query->identifier('Authors.id')),
        ])
            ->contain('Articles')
            ->groupBy(['Authors.id'])
            ->having(['cnt' => greaterThanOrEquals(1)], ['cnt' => 'integer'])
            ->toArray();

        $this->assertNotEmpty($result);
    }

    /**
     * Subquery strategy when the same alias is referenced by both ORDER BY
     * and HAVING. The HAVING branch must not re-add an alias already
     * preserved by the ORDER BY branch.
     */
    public function testSubqueryWithHavingAndOrderOnSameAlias(): void
    {
        $this->skipIf(
            ConnectionManager::get('test')->getDriver() instanceof Sqlserver,
            'Sql Server does not provide a portable LENGTH() function',
        );

        $Authors = $this->getTableLocator()->get('Authors');
        $Authors->Articles->setStrategy(Association::STRATEGY_SUBQUERY);

        $query = $Authors->find();
        $result = $query->select([
            'name_length' => $query->func()->length(['Authors.name' => 'identifier']),
        ])
            ->enableAutoFields()
            ->contain('Articles')
            ->groupBy(['Authors.id'])
            ->having(['name_length' => greaterThan(4)], ['name_length' => 'integer'])
            ->orderBy(['name_length' => 'DESC'])
            ->toArray();

        $this->assertNotEmpty($result);
    }

    /**
     * Subquery strategy + HAVING on an aggregate alias.
     * The aggregate must be preserved in SELECT but skipped in GROUP BY.
     */
    public function testSubqueryWithHavingOnAggregateAlias(): void
    {
        $Authors = $this->getTableLocator()->get('Authors');
        $Authors->Articles->setStrategy(Association::STRATEGY_SUBQUERY);

        $query = $Authors->find();
        $result = $query->select([
            'Authors.id',
            'Authors.name',
            'article_count' => $query->func()->count($query->identifier('Articles.id')),
        ])
            ->leftJoinWith('Articles')
            ->contain('Articles')
            ->groupBy(['Authors.id', 'Authors.name'])
            ->having(['article_count' => greaterThan(0)], ['article_count' => 'integer'])
            ->toArray();

        $this->assertNotEmpty($result);
    }

    /**
     * Subquery strategy + HAVING on an aggregate alias written as raw SQL.
     */
    public function testSubqueryWithHavingOnRawAggregateAlias(): void
    {
        $driver = ConnectionManager::get('test')->getDriver();
        $this->skipIf(
            $driver instanceof Postgres || $driver instanceof Sqlserver,
            'HAVING cannot reference a raw SQL SELECT alias on this database',
        );

        $Authors = $this->getTableLocator()->get('Authors');
        $Authors->Articles->setStrategy(Association::STRATEGY_SUBQUERY);

        $query = $Authors->find();
        $result = $query->select([
            'Authors.id',
            'article_count' => $query->expr('COUNT(Articles.id)'),
            'max_article' => 'MAX(Articles.id)',
        ])
            ->leftJoinWith('Articles')
            ->contain('Articles')
            ->groupBy(['Authors.id'])
            ->having(
                ['article_count >' => 0, 'max_article >' => 0],
                ['article_count' => 'integer', 'max_article' => 'integer'],
            )
            ->toArray();

        $this->assertNotEmpty($result);
    }

    /**
     * Tests subquery strategy when the parent query uses HAVING on a SELECT alias.
     *
     * The alias must be preserved in the generated subquery SELECT, otherwise the
     * HAVING clause references a column that no longer exists.
     */
    public function testSubqueryWithHavingOnSelectAlias(): void
    {
        $this->skipIf(
            ConnectionManager::get('test')->getDriver() instanceof Sqlserver,
            'Sql Server does not provide a portable LENGTH() function',
        );

        $Authors = $this->getTableLocator()->get('Authors');
        $Authors->Articles->setStrategy(Association::STRATEGY_SUBQUERY);

        $query = $Authors->find();
        $result = $query->select([
            'name_length' => $query->func()->length(['Authors.name' => 'identifier']),
        ])
            ->enableAutoFields()
            ->contain('Articles')
            ->groupBy(['Authors.id'])
            ->having(['name_length' => greaterThan(5)], ['name_length' => 'integer'])
            ->toArray();

        $names = array_map(fn(EntityInterface $author): string => $author->name, $result);
        sort($names);
        $this->assertSame(['garrett', 'mariano'], $names);
    }

    /**
     * Subquery strategy with a self-referential HasMany association.
     *
     * When source and target alias are the same (e.g. a tree structure
     * with parent_id), the subquery join alias must not collide with
     * the outer query's table alias, which would cause
     * "Column 'X.id' in SELECT is ambiguous" errors.
     */
    public function testSubqueryWithSelfReferentialAssociation(): void
    {
        $Categories = $this->getTableLocator()->get('Categories');
        $Categories->hasMany('ChildCategories', [
            'className' => 'Categories',
            'foreignKey' => 'parent_id',
            'strategy' => Association::STRATEGY_SUBQUERY,
        ]);

        $Categories->ChildCategories->hasMany('ChildCategories', [
            'className' => 'Categories',
            'foreignKey' => 'parent_id',
            'strategy' => Association::STRATEGY_SUBQUERY,
        ]);

        $result = $Categories->find()
            ->where(['Categories.parent_id' => 0])
            ->contain('ChildCategories.ChildCategories')
            ->toArray();

        $this->assertNotEmpty($result);
        foreach ($result as $category) {
            $this->assertIsArray($category->child_categories);
        }

        $nestedPropertyLoaded = false;
        foreach ($result as $category) {
            foreach ($category->child_categories as $childCategory) {
                if (isset($childCategory->child_categories)) {
                    $this->assertIsArray($childCategory->child_categories);
                    $nestedPropertyLoaded = true;
                }
                if (!empty($childCategory->child_categories)) {
                    $nestedPropertyLoaded = true;
                }
            }
        }

        $this->assertTrue($nestedPropertyLoaded);
    }

    /**
     * Subquery strategy with a self-referential HasMany association whose source
     * alias already ends in `_subquery`.
     *
     * The generated alias for the derived table must not collide with the outer
     * table alias or SQLite will see ambiguous references.
     */
    public function testSubqueryWithSelfReferentialAssociationAliasAlreadyUsingSubquerySuffix(): void
    {
        $Categories = $this->getTableLocator()->get('Categories');
        $Categories->hasMany('Categories_subquery', [
            'className' => 'Categories',
            'foreignKey' => 'parent_id',
            'strategy' => Association::STRATEGY_SUBQUERY,
        ]);

        $Categories->Categories_subquery->hasMany('Categories_subquery', [
            'className' => 'Categories',
            'foreignKey' => 'parent_id',
            'strategy' => Association::STRATEGY_SUBQUERY,
        ]);

        $result = $Categories->find()
            ->where(['Categories.parent_id' => 0])
            ->contain('Categories_subquery.Categories_subquery')
            ->toArray();

        $this->assertNotEmpty($result);
        foreach ($result as $category) {
            $this->assertIsArray($category->categories_subquery);
            foreach ($category->categories_subquery as $childCategory) {
                $this->assertTrue(isset($childCategory->categories_subquery));
                $this->assertIsArray($childCategory->categories_subquery);
            }
        }
    }

    /**
     * Assertion method for order by clause contents.
     *
     * @param array $expected The expected join clause.
     * @param \Cake\ORM\Query\SelectQuery $query The query to check.
     */
    protected function assertJoin($expected, $query): void
    {
        if ($this->autoQuote) {
            $quoter = $query->getConnection()->getDriver()->quoter();
            foreach ($expected as &$join) {
                $join['table'] = $quoter->quoteIdentifier($join['table']);
                if ($join['conditions']) {
                    $quoter->quoteExpression($join['conditions']);
                }
            }
        }
        $this->assertEquals($expected, array_values($query->clause('join')));
    }

    /**
     * Assertion method for where clause contents.
     *
     * @param \Cake\Database\QueryExpression $expected The expected where clause.
     * @param \Cake\ORM\Query\SelectQuery $query The query to check.
     */
    protected function assertWhereClause($expected, $query): void
    {
        if ($this->autoQuote) {
            $expected->traverse($query->getConnection()->getDriver()->quoter()->quoteExpression(...));
        }
        $this->assertEquals($expected, $query->clause('where'));
    }

    /**
     * Assertion method for order by clause contents.
     *
     * @param \Cake\Database\QueryExpression $expected The expected where clause.
     * @param \Cake\ORM\Query\SelectQuery $query The query to check.
     */
    protected function assertOrderClause($expected, $query): void
    {
        if ($this->autoQuote) {
            $query->getConnection()->getDriver()->quoter()->quoteExpression($expected);
        }
        $this->assertEquals($expected, $query->clause('order'));
    }

    /**
     * Assertion method for select clause contents.
     *
     * @param array $expected Array of expected fields.
     * @param \Cake\ORM\Query\SelectQuery $query The query to check.
     */
    protected function assertSelectClause($expected, $query): void
    {
        if ($this->autoQuote) {
            $driver = $query->getConnection()->getDriver();
            foreach ($expected as $key => $value) {
                $expected[$driver->quoteIdentifier($key)] = $driver->quoteIdentifier($value);
                unset($expected[$key]);
            }
        }
        $this->assertEquals($expected, $query->clause('select'));
    }

    /**
     * Tests that unlinking calls the right methods
     */
    public function testUnlinkSuccess(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $assoc = $this->author->Articles;

        $entity = $this->author->get(1, ...['contain' => 'Articles']);
        $initial = $entity->articles;
        $this->assertCount(2, $initial);

        $assoc->unlink($entity, $entity->articles);
        $this->assertEmpty($entity->get('articles'), 'Property should be empty');

        $new = $this->author->get(2, ...['contain' => 'Articles']);
        $this->assertCount(0, $new->articles, 'DB should be clean');
        $this->assertSame(4, $this->author->find()->count(), 'Authors should still exist');
        $this->assertSame(3, $articles->find()->count(), 'Articles should still exist');
    }

    /**
     * Tests that unlink with an empty array does nothing
     */
    public function testUnlinkWithEmptyArray(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $assoc = $this->author->Articles;

        $entity = $this->author->get(1, ...['contain' => 'Articles']);
        $initial = $entity->articles;
        $this->assertCount(2, $initial);

        $assoc->unlink($entity, []);

        $new = $this->author->get(1, ...['contain' => 'Articles']);
        $this->assertCount(2, $new->articles, 'Articles should remain linked');
        $this->assertSame(4, $this->author->find()->count(), 'Authors should still exist');
        $this->assertSame(3, $articles->find()->count(), 'Articles should still exist');
    }

    /**
     * Tests that link only uses a single database transaction
     */
    public function testLinkUsesSingleTransaction(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $assoc = $this->author->Articles;

        // Ensure author in fixture has zero associated articles
        $entity = $this->author->get(2, ...['contain' => 'Articles']);
        $initial = $entity->articles;
        $this->assertCount(0, $initial);

        // Ensure that after each model is saved, we are still within a transaction.
        $listenerAfterSave = function ($e, $entity, $options) use ($articles): void {
            $this->assertTrue(
                $articles->getConnection()->inTransaction(),
                'Multiple transactions used to save associated models.',
            );
        };
        $articles->getEventManager()->on('Model.afterSave', $listenerAfterSave);

        $options = ['atomic' => false];
        $assoc->link($entity, $articles->find('all')->toArray(), $options);

        // Ensure that link was successful.
        $new = $this->author->get(2, ...['contain' => 'Articles']);
        $this->assertCount(3, $new->articles);
    }

    /**
     * Test that saveAssociated() fails on non-empty, non-iterable value
     */
    public function testSaveAssociatedNotEmptyNotIterable(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Could not save comments, it cannot be traversed');
        $articles = $this->getTableLocator()->get('Articles');
        $association = $articles->hasMany('Comments', [
            'saveStrategy' => HasMany::SAVE_APPEND,
        ]);

        $entity = $articles->newEmptyEntity();
        $entity->set('comments', 'oh noes');

        $association->saveAssociated($entity);
    }

    /**
     * Data provider for empty values.
     */
    public static function emptySetDataProvider(): array
    {
        return [
            [''],
            [false],
            [null],
            [[]],
        ];
    }

    /**
     * Test that saving empty sets with the `append` strategy does not
     * affect the associated records for not yet persisted parent entities.
     *
     * @param mixed $value Empty value.
     */
    #[DataProvider('emptySetDataProvider')]
    public function testSaveAssociatedEmptySetWithAppendStrategyDoesNotAffectAssociatedRecordsOnCreate(
        mixed $value,
    ): void {
        $articles = $this->getTableLocator()->get('Articles');
        $association = $articles->hasMany('Comments', [
            'saveStrategy' => HasMany::SAVE_APPEND,
        ]);

        $comments = $association->find();
        $this->assertNotEmpty($comments);

        $entity = $articles->newEmptyEntity();
        $entity->set('comments', $value);

        $this->assertSame($entity, $association->saveAssociated($entity));
        $this->assertEquals($value, $entity->get('comments'));
        $this->assertEquals($comments, $association->find());
    }

    /**
     * Test that saving empty sets with the `append` strategy does not
     * affect the associated records for already persisted parent entities.
     *
     * @param mixed $value Empty value.
     */
    #[DataProvider('emptySetDataProvider')]
    public function testSaveAssociatedEmptySetWithAppendStrategyDoesNotAffectAssociatedRecordsOnUpdate(
        mixed $value,
    ): void {
        $articles = $this->getTableLocator()->get('Articles');
        $association = $articles->hasMany('Comments', [
            'saveStrategy' => HasMany::SAVE_APPEND,
        ]);

        $entity = $articles->get(1, ...[
            'contain' => ['Comments'],
        ]);
        $comments = $entity->get('comments');
        $this->assertNotEmpty($comments);

        $entity->set('comments', $value);
        $this->assertSame($entity, $association->saveAssociated($entity));
        $this->assertEquals($value, $entity->get('comments'));

        $entity = $articles->get(1, ...[
            'contain' => ['Comments'],
        ]);
        $this->assertEquals($comments, $entity->get('comments'));
    }

    /**
     * Test that saving empty sets with the `replace` strategy does not
     * affect the associated records for not yet persisted parent entities.
     *
     * @param mixed $value Empty value.
     */
    #[DataProvider('emptySetDataProvider')]
    public function testSaveAssociatedEmptySetWithReplaceStrategyDoesNotAffectAssociatedRecordsOnCreate(
        mixed $value,
    ): void {
        $articles = $this->getTableLocator()->get('Articles');
        $association = $articles->hasMany('Comments', [
            'saveStrategy' => HasMany::SAVE_REPLACE,
        ]);

        $comments = $association->find();
        $this->assertNotEmpty($comments);

        $entity = $articles->newEmptyEntity();
        $entity->set('comments', $value);

        $this->assertSame($entity, $association->saveAssociated($entity));
        $this->assertEquals($value, $entity->get('comments'));
        $this->assertEquals($comments, $association->find());
    }

    /**
     * Test that saving empty sets with the `replace` strategy does remove
     * the associated records for already persisted parent entities.
     *
     * @param mixed $value Empty value.
     */
    #[DataProvider('emptySetDataProvider')]
    public function testSaveAssociatedEmptySetWithReplaceStrategyRemovesAssociatedRecordsOnUpdate(mixed $value): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $association = $articles->hasMany('Comments', [
            'saveStrategy' => HasMany::SAVE_REPLACE,
        ]);

        $entity = $articles->get(1, ...[
            'contain' => ['Comments'],
        ]);
        $comments = $entity->get('comments');
        $this->assertNotEmpty($comments);

        $entity->set('comments', $value);
        $this->assertSame($entity, $association->saveAssociated($entity));
        $this->assertEquals([], $entity->get('comments'));

        $entity = $articles->get(1, ...[
            'contain' => ['Comments'],
        ]);
        $this->assertEmpty($entity->get('comments'));
    }

    /**
     * Test that the associated entities are not saved when there's any rule
     * that fail on them and the errors are correctly set on the original entity.
     */
    public function testSaveAssociatedWithFailedRuleOnAssociated(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->hasMany('Comments');
        $comments = $this->getTableLocator()->get('Comments');
        $comments->belongsTo('Users');
        $rules = $comments->rulesChecker();
        $rules->add($rules->existsIn('user_id', 'Users'));
        $article = $articles->newEntity(
            [
                'title' => 'Bakeries are sky rocketing',
                'body' => 'All because of cake',
                'comments' => [
                    [
                        'user_id' => 1,
                        'comment' => 'That is true!',
                    ],
                    [
                        'user_id' => 999, // This rule will fail because the user doesn't exist
                        'comment' => 'Of course',
                    ],
                ],
            ],
            ['associated' => ['Comments']],
        );
        $this->assertFalse($article->hasErrors());
        $this->assertFalse($articles->save($article, ['associated' => ['Comments']]));
        $this->assertTrue($article->hasErrors());
        $this->assertFalse($article->comments[0]->hasErrors());
        $this->assertTrue($article->comments[1]->hasErrors());
        $this->assertNotEmpty($article->comments[1]->getErrors());
        $expected = [
            'user_id' => [
                'existsIn' => __('This value does not exist'),
            ],
        ];
        $this->assertEquals($expected, $article->comments[1]->getErrors());
    }

    /**
     * Tests that providing an invalid strategy throws an exception
     */
    public function testInvalidSaveStrategy(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $articles = $this->getTableLocator()->get('Articles');

        $association = $articles->hasMany('Comments');
        $association->setSaveStrategy('anotherThing');
    }

    /**
     * Tests saveStrategy
     */
    public function testSetSaveStrategy(): void
    {
        $articles = $this->getTableLocator()->get('Articles');

        $association = $articles->hasMany('Comments');
        $this->assertSame($association, $association->setSaveStrategy(HasMany::SAVE_REPLACE));
        $this->assertSame(HasMany::SAVE_REPLACE, $association->getSaveStrategy());
    }

    /**
     * Test that save works with replace saveStrategy and are not deleted once they are not null
     */
    public function testSaveReplaceSaveStrategy(): void
    {
        $authors = $this->getTableLocator()->get('Authors');
        $authors->Articles->setSaveStrategy(HasMany::SAVE_REPLACE);

        $entity = $authors->newEntity([
            'name' => 'mylux',
            'articles' => [
                ['title' => 'One Random Post', 'body' => 'The cake is not a lie'],
                ['title' => 'Another Random Post', 'body' => 'The cake is nice'],
                ['title' => 'One more random post', 'body' => 'The cake is forever'],
            ],
        ], ['associated' => ['Articles']]);

        $entity = $authors->save($entity, ['associated' => ['Articles']]);
        $sizeArticles = count($entity->articles);
        $this->assertSame(
            $sizeArticles,
            $authors->Articles->find('all')->where(['author_id' => $entity['id']])->count(),
        );

        $articleId = $entity->articles[0]->id;
        unset($entity->articles[0]);
        $entity->setDirty('articles', true);

        $authors->save($entity, ['associated' => ['Articles']]);

        $this->assertSame(
            $sizeArticles - 1,
            $authors->Articles->find('all')->where(['author_id' => $entity['id']])->count(),
        );
        $this->assertTrue($authors->Articles->exists(['id' => $articleId]));
    }

    /**
     * Test that save works with replace saveStrategy conditions
     */
    public function testSaveReplaceSaveStrategyClosureConditions(): void
    {
        $authors = $this->getTableLocator()->get('Authors');
        $authors
            ->Articles
            ->setDependent(true)
            ->setSaveStrategy('replace')
            ->setConditions(function (): array {
                return ['published' => 'Y'];
            });

        $entity = $authors->newEntity([
            'name' => 'mylux',
            'articles' => [
                ['title' => 'Not matching conditions', 'body' => '', 'published' => 'N'],
                ['title' => 'Random Post', 'body' => 'The cake is nice', 'published' => 'Y'],
                ['title' => 'Another Random Post', 'body' => 'The cake is yummy', 'published' => 'Y'],
                ['title' => 'One more random post', 'body' => 'The cake is forever', 'published' => 'Y'],
            ],
        ], ['associated' => ['Articles']]);

        $entity = $authors->save($entity, ['associated' => ['Articles']]);
        $sizeArticles = count($entity->articles);
        // Should be one fewer because of conditions.
        $this->assertSame(
            $sizeArticles - 1,
            $authors->Articles->find('all')->where(['author_id' => $entity['id']])->count(),
        );

        $articleId = $entity->articles[0]->id;
        unset($entity->articles[0], $entity->articles[1]);
        $entity->setDirty('articles', true);

        $authors->save($entity, ['associated' => ['Articles']]);

        $this->assertSame(
            $sizeArticles - 2,
            $authors->Articles->find('all')->where(['author_id' => $entity['id']])->count(),
        );

        // Should still exist because it doesn't match the association conditions.
        $articles = $this->getTableLocator()->get('Articles');
        $this->assertTrue($articles->exists(['id' => $articleId]));
    }

    /**
     * Test that save works with replace saveStrategy, replacing the already persisted entities even if no new entities are passed
     */
    public function testSaveReplaceSaveStrategyNotAdding(): void
    {
        $authors = $this->getTableLocator()->get('Authors');
        $authors->Articles->setSaveStrategy('replace');

        $entity = $authors->newEntity([
            'name' => 'mylux',
            'articles' => [
                ['title' => 'One Random Post', 'body' => 'The cake is not a lie'],
                ['title' => 'Another Random Post', 'body' => 'The cake is nice'],
                ['title' => 'One more random post', 'body' => 'The cake is forever'],
            ],
        ], ['associated' => ['Articles']]);

        $entity = $authors->save($entity, ['associated' => ['Articles']]);
        $sizeArticles = count($entity->articles);
        $this->assertCount($sizeArticles, $authors->Articles->find('all')->where(['author_id' => $entity['id']]));

        $entity->set('articles', []);

        $entity = $authors->save($entity, ['associated' => ['Articles']]);

        $this->assertCount(0, $authors->Articles->find('all')->where(['author_id' => $entity['id']]));
    }

    /**
     * Test that save works with append saveStrategy not deleting or setting null anything
     */
    public function testSaveAppendSaveStrategy(): void
    {
        $authors = $this->getTableLocator()->get('Authors');
        $authors->Articles->setSaveStrategy('append');

        $entity = $authors->newEntity([
            'name' => 'mylux',
            'articles' => [
                ['title' => 'One Random Post', 'body' => 'The cake is not a lie'],
                ['title' => 'Another Random Post', 'body' => 'The cake is nice'],
                ['title' => 'One more random post', 'body' => 'The cake is forever'],
            ],
        ], ['associated' => ['Articles']]);

        $entity = $authors->save($entity, ['associated' => ['Articles']]);
        $sizeArticles = count($entity->articles);

        $this->assertSame(
            $sizeArticles,
            $authors->Articles->find('all')->where(['author_id' => $entity['id']])->count(),
        );

        $articleId = $entity->articles[0]->id;
        unset($entity->articles[0]);
        $entity->setDirty('articles', true);

        $authors->save($entity, ['associated' => ['Articles']]);

        $this->assertSame(
            $sizeArticles,
            $authors->Articles->find('all')->where(['author_id' => $entity['id']])->count(),
        );
        $this->assertTrue($authors->Articles->exists(['id' => $articleId]));
    }

    /**
     * Test that save has append as the default save strategy
     */
    public function testSaveDefaultSaveStrategy(): void
    {
        $authors = $this->getTableLocator()->get('Authors');
        $authors->Articles->setSaveStrategy(HasMany::SAVE_APPEND);
        $this->assertSame(HasMany::SAVE_APPEND, $authors->getAssociation('Articles')->getSaveStrategy());
    }

    /**
     * Test that the associated entities are unlinked and deleted when they are dependent
     */
    public function testSaveReplaceSaveStrategyDependent(): void
    {
        $authors = $this->getTableLocator()->get('Authors');
        $authors->Articles->setSaveStrategy(HasMany::SAVE_REPLACE)->setDependent(true);

        $entity = $authors->newEntity([
            'name' => 'mylux',
            'articles' => [
                ['title' => 'One Random Post', 'body' => 'The cake is not a lie'],
                ['title' => 'Another Random Post', 'body' => 'The cake is nice'],
                ['title' => 'One more random post', 'body' => 'The cake is forever'],
            ],
        ], ['associated' => ['Articles']]);

        $entity = $authors->save($entity, ['associated' => ['Articles']]);
        $sizeArticles = count($entity->articles);
        $this->assertSame(
            $sizeArticles,
            $authors->Articles->find('all')->where(['author_id' => $entity['id']])->count(),
        );

        $articleId = $entity->articles[0]->id;
        unset($entity->articles[0]);
        $entity->setDirty('articles', true);

        $authors->save($entity, ['associated' => ['Articles']]);

        $this->assertSame(
            $sizeArticles - 1,
            $authors->Articles->find('all')->where(['author_id' => $entity['id']])->count(),
        );
        $this->assertFalse($authors->Articles->exists(['id' => $articleId]));
    }

    /**
     * Test that the associated entities are unlinked and deleted when they are dependent
     * when associated entities array is indexed by string keys
     */
    public function testSaveReplaceSaveStrategyDependentWithStringKeys(): void
    {
        $authors = $this->getTableLocator()->get('Authors');
        $authors->Articles->setSaveStrategy(HasMany::SAVE_REPLACE)->setDependent(true);

        $entity = $authors->newEntity([
            'name' => 'mylux',
            'articles' => [
                ['title' => 'One Random Post', 'body' => 'The cake is not a lie'],
                ['title' => 'Another Random Post', 'body' => 'The cake is nice'],
                ['title' => 'One more random post', 'body' => 'The cake is forever'],
            ],
        ], ['associated' => ['Articles']]);

        $entity = $authors->saveOrFail($entity, ['associated' => ['Articles']]);
        $sizeArticles = count($entity->articles);
        $this->assertSame(
            $sizeArticles,
            $authors->Articles->find('all')->where(['author_id' => $entity['id']])->count(),
        );

        $articleId = $entity->articles[0]->id;
        $entity->articles = [
            'one' => $entity->articles[1],
            'two' => $entity->articles[2],
        ];

        $authors->saveOrFail($entity, ['associated' => ['Articles']]);

        $this->assertSame(
            $sizeArticles - 1,
            $authors->Articles->find('all')->where(['author_id' => $entity['id']])->count(),
        );
        $this->assertFalse($authors->Articles->exists(['id' => $articleId]));
    }

    /**
     * Test that the associated entities are unlinked and deleted when they are dependent
     *
     * In the future this should change and apply the finder.
     */
    public function testSaveReplaceSaveStrategyDependentWithConditions(): void
    {
        $this->getTableLocator()->clear();
        $this->setAppNamespace('TestApp');

        $authors = $this->getTableLocator()->get('Authors');
        $authors
            ->Articles
            ->setSaveStrategy(HasMany::SAVE_REPLACE)
            ->setDependent(true)
            ->setFinder('published');
        $articles = $authors->Articles->getTarget();

        // Remove an article from the association finder scope
        $articles->updateAll(['published' => 'N'], ['author_id' => 1, 'title' => 'Third Article']);

        $entity = $authors->get(1, ...['contain' => ['Articles']]);
        $data = [
            'name' => 'updated',
            'articles' => [
                ['title' => 'New First', 'body' => 'New First', 'published' => 'Y'],
            ],
        ];
        $entity = $authors->patchEntity($entity, $data, ['associated' => ['Articles']]);
        $entity = $authors->save($entity, ['associated' => ['Articles']]);

        // Should only have one article left as we 'replaced' the others.
        $this->assertCount(1, $entity->articles);

        // No additional records in db.
        $this->assertCount(
            1,
            $authors->Articles->find()->where(['author_id' => 1])->toArray(),
        );

        $others = $articles->find('all')
            ->where(['Articles.author_id' => 1, 'published' => 'N'])
            ->orderByAsc('title')
            ->toArray();
        $this->assertCount(
            1,
            $others,
            'Record not matching association condition should stay',
        );
        $this->assertSame('Third Article', $others[0]->title);
    }

    /**
     * Test that the associated entities are unlinked and deleted when they have a not nullable foreign key
     */
    public function testSaveReplaceSaveStrategyNotNullable(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->hasMany('Comments', ['saveStrategy' => HasMany::SAVE_REPLACE]);

        $article = $articles->newEntity([
            'title' => 'Bakeries are sky rocketing',
            'body' => 'All because of cake',
            'comments' => [
                [
                    'user_id' => 1,
                    'comment' => 'That is true!',
                ],
                [
                    'user_id' => 2,
                    'comment' => 'Of course',
                ],
            ],
        ], ['associated' => ['Comments']]);

        $article = $articles->save($article, ['associated' => ['Comments']]);
        $commentId = $article->comments[0]->id;
        $sizeComments = count($article->comments);

        $this->assertSame(
            $sizeComments,
            $articles->Comments->find('all')->where(['article_id' => $article->id])->count(),
        );
        $this->assertTrue($articles->Comments->exists(['id' => $commentId]));

        unset($article->comments[0]);
        $article->setDirty('comments', true);
        $article = $articles->save($article, ['associated' => ['Comments']]);

        $this->assertSame(
            $sizeComments - 1,
            $articles->Comments->find('all')->where(['article_id' => $article->id])->count(),
        );
        $this->assertFalse($articles->Comments->exists(['id' => $commentId]));
    }

    /**
     * Test that the associated entities are unlinked and deleted when they have a not nullable foreign key
     */
    public function testSaveReplaceSaveStrategyAdding(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->hasMany('Comments', ['saveStrategy' => HasMany::SAVE_REPLACE]);

        $article = $articles->newEntity([
            'title' => 'Bakeries are sky rocketing',
            'body' => 'All because of cake',
            'comments' => [
                [
                    'user_id' => 1,
                    'comment' => 'That is true!',
                ],
                [
                    'user_id' => 2,
                    'comment' => 'Of course',
                ],
            ],
        ], ['associated' => ['Comments']]);

        $article = $articles->save($article, ['associated' => ['Comments']]);
        $commentId = $article->comments[0]->id;
        $sizeComments = count($article->comments);
        $articleId = $article->id;

        $this->assertSame(
            $sizeComments,
            $articles->Comments->find('all')->where(['article_id' => $article->id])->count(),
        );
        $this->assertTrue($articles->Comments->exists(['id' => $commentId]));

        unset($article->comments[0]);
        $article->comments[] = $articles->Comments->newEntity([
            'user_id' => 1,
            'comment' => 'new comment',
        ]);

        $article->setDirty('comments', true);
        $article = $articles->save($article, ['associated' => ['Comments']]);

        $this->assertSame(
            $sizeComments,
            $articles->Comments->find('all')->where(['article_id' => $article->id])->count(),
        );
        $this->assertFalse($articles->Comments->exists(['id' => $commentId]));
        $this->assertTrue($articles->Comments->exists(['comment' => 'new comment', 'article_id' => $articleId]));
    }

    /**
     * Tests that dependent, non-cascading deletes are using the association
     * conditions for deleting associated records.
     */
    public function testHasManyNonCascadingUnlinkDeleteUsesAssociationConditions(): void
    {
        $Articles = $this->getTableLocator()->get('Articles');
        $Comments = $Articles->hasMany('Comments', [
            'dependent' => true,
            'cascadeCallbacks' => false,
            'saveStrategy' => HasMany::SAVE_REPLACE,
            'conditions' => [
                'Comments.published' => 'Y',
            ],
        ]);

        $article = $Articles->newEntity([
            'title' => 'Title',
            'body' => 'Body',
            'comments' => [
                [
                    'user_id' => 1,
                    'comment' => 'First comment',
                    'published' => 'Y',
                ],
                [
                    'user_id' => 1,
                    'comment' => 'Second comment',
                    'published' => 'Y',
                ],
            ],
        ]);
        $article = $Articles->save($article);
        $this->assertNotEmpty($article);

        $comment3 = $Comments->getTarget()
            ->newEntity([
                'article_id' => $article->get('id'),
                'user_id' => 1,
                'comment' => 'Third comment',
                'published' => 'N',
            ]);
        $comment3 = $Comments->getTarget()->save($comment3);
        $this->assertNotEmpty($comment3);

        $this->assertSame(
            3,
            $Comments->getTarget()
                ->find()
                ->where(['Comments.article_id' => $article->get('id')])
                ->count(),
        );

        unset($article->comments[1]);
        $article->setDirty('comments', true);

        $article = $Articles->save($article);
        $this->assertNotEmpty($article);

        // Given the association condition of `'Comments.published' => 'Y'`,
        // it is expected that only one of the three linked comments are
        // actually being deleted, as only one of them matches the
        // association condition.
        $this->assertSame(
            2,
            $Comments->getTarget()
                ->find()
                ->where(['Comments.article_id' => $article->get('id')])
                ->count(),
        );
    }

    /**
     * Tests that non-dependent, non-cascading deletes are using the association
     * conditions for updating associated records.
     */
    public function testHasManyNonDependentNonCascadingUnlinkUpdateUsesAssociationConditions(): void
    {
        $Authors = $this->getTableLocator()->get('Authors');
        $Authors->associations()->removeAll();
        $Articles = $Authors->hasMany('Articles', [
            'dependent' => false,
            'cascadeCallbacks' => false,
            'saveStrategy' => HasMany::SAVE_REPLACE,
            'conditions' => [
                'Articles.published' => 'Y',
            ],
        ]);

        $author = $Authors->newEntity([
            'name' => 'Name',
            'articles' => [
                [
                    'title' => 'First article',
                    'body' => 'First article',
                    'published' => 'Y',
                ],
                [
                    'title' => 'Second article',
                    'body' => 'Second article',
                    'published' => 'Y',
                ],
            ],
        ]);
        $author = $Authors->save($author);
        $this->assertNotEmpty($author);

        $article3 = $Articles->getTarget()
            ->newEntity([
                'author_id' => $author->get('id'),
                'title' => 'Third article',
                'body' => 'Third article',
                'published' => 'N',
            ]);
        $article3 = $Articles->getTarget()->save($article3);
        $this->assertNotEmpty($article3);

        $this->assertSame(
            3,
            $Articles->getTarget()
                ->find()
                ->where(['Articles.author_id' => $author->get('id')])
                ->count(),
        );

        $article2 = $author->articles[1];
        unset($author->articles[1]);
        $author->setDirty('articles', true);

        $author = $Authors->save($author);
        $this->assertNotEmpty($author);

        // Given the association condition of `'Articles.published' => 'Y'`,
        // it is expected that only one of the three linked articles are
        // actually being unlinked (nulled), as only one of them matches the
        // association condition.
        $this->assertSame(
            2,
            $Articles->getTarget()
                ->find()
                ->where(['Articles.author_id' => $author->get('id')])
                ->count(),
        );
        $this->assertNull($Articles->get($article2->get('id'))->get('author_id'));
        $this->assertEquals($author->get('id'), $Articles->get($article3->get('id'))->get('author_id'));
    }

    public function testEagerLoaderConnectionRole(): void
    {
        $this->skipIf(!extension_loaded('pdo_sqlite'), 'Skipping as SQLite extension is missing');

        Log::setConfig('queries', [
            'className' => 'Array',
            'scopes' => ['queriesLog'],
        ]);

        ConnectionManager::setConfig('test_read_write', [
            'className' => Connection::class,
            'driver' => Sqlite::class,
            'write' => [
                'database' => ':memory:',
                'cached' => 'shared', // used so role configs are unique
                'log' => true,
            ],
            'read' => [
                'database' => ':memory:',
                'log' => true,
            ],
        ]);

        $connection = ConnectionManager::get('test_read_write');
        $this->assertNotSame(
            $connection->getDriver(Connection::ROLE_READ),
            $connection->getDriver(Connection::ROLE_WRITE),
        );

        // Create belongs to many relationships with unique table names
        $driver = $connection->getDriver(Connection::ROLE_WRITE);
        $driver->execute('CREATE TABLE unique_items (id int PRIMARY KEY, article_id int);');
        $driver->execute('CREATE TABLE articles (id int PRIMARY KEY);');

        $driver = $connection->getDriver(Connection::ROLE_READ);
        $driver->execute('CREATE TABLE unique_items (id int PRIMARY KEY, article_id int);');
        $driver->execute('CREATE TABLE articles (id int PRIMARY KEY);');
        $driver->execute('INSERT INTO unique_items (id, article_id) VALUES (1, 1)');
        $driver->execute('INSERT INTO articles (id) VALUES (1)');

        $articles = $this->getTableLocator()->get('Articles')->setConnection($connection);
        $articles->hasMany('UniqueItems')->setStrategy('select')->getTarget()->setConnection($connection);

        $query = $articles->find();
        $this->assertSame(
            Connection::ROLE_WRITE,
            $query->getConnectionRole(),
            'This test assumes select queries still default to write role',
        );

        $results = $query->contain('UniqueItems')->useReadRole()->toArray();
        $this->assertCount(1, $results);
        $this->assertCount(1, $results[0]->unique_items);
        $this->assertSame(1, $results[0]->unique_items[0]->id);

        $logs = Log::engine('queries')->read();
        $this->assertNotEmpty($logs);

        foreach ($logs as $log) {
            if (
                str_contains($log, 'FROM articles')
                || str_contains($log, 'FROM unique_items')
            ) {
                $this->assertStringContainsString('role=read', $log);
            }
        }
    }
}
