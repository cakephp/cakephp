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
namespace Cake\Test\TestCase\ORM\Query;

use Cake\Database\Driver\Sqlite;
use Cake\Database\Driver\Sqlserver;
use Cake\Database\Exception\DatabaseException;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\ResultSetDecorator;
use Cake\ORM\Entity;
use Cake\ORM\Marshaller;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use TestApp\Model\Entity\OpenArticleEntity;

/**
 * Integration tests for table operations involving composite keys
 */
class CompositeKeysTest extends TestCase
{
    /**
     * Fixture to be used
     *
     * @var array<string>
     */
    protected array $fixtures = [
        'core.CompositeIncrements',
        'core.SiteArticles',
        'core.SiteArticlesTags',
        'core.SiteAuthors',
        'core.SiteTags',
    ];

    /**
     * @var \Cake\Datasource\ConnectionInterface
     */
    protected $connection;

    /**
     * setUp method
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = ConnectionManager::get('test');
    }

    /**
     * Data provider for the two types of strategies HasOne implements
     */
    public static function strategiesProviderHasOne(): array
    {
        return [['join'], ['select']];
    }

    /**
     * Data provider for the two types of strategies HasMany implements
     */
    public static function strategiesProviderHasMany(): array
    {
        return [['subquery'], ['select']];
    }

    /**
     * Data provider for the two types of strategies BelongsTo implements
     */
    public static function strategiesProviderBelongsTo(): array
    {
        return [['join'], ['select']];
    }

    /**
     * Data provider for the two types of strategies BelongsToMany implements
     */
    public static function strategiesProviderBelongsToMany(): array
    {
        return [['subquery'], ['select']];
    }

    /**
     * Test that you cannot save rows with composite keys if some columns are missing.
     */
    public function testSaveNewErrorCompositeKeyNoIncrement(): void
    {
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessage('Cannot insert row, some of the primary key values are missing');
        $articles = $this->getTableLocator()->get('SiteArticles');
        $article = $articles->newEntity(['site_id' => 1, 'author_id' => 1, 'title' => 'testing']);
        $articles->save($article);
    }

    /**
     * Test that saving into composite primary keys where one column is missing & autoIncrement works.
     *
     * SQLite is skipped because it doesn't support autoincrement composite keys.
     */
    public function testSaveNewCompositeKeyIncrement(): void
    {
        $this->skipIfSqlite();
        $table = $this->getTableLocator()->get('CompositeIncrements');
        $thing = $table->newEntity(['account_id' => 3, 'name' => 'new guy']);
        $this->assertSame($thing, $table->save($thing));
        $this->assertNotEmpty($thing->id, 'Primary key should have been populated');
        $this->assertSame(3, $thing->account_id);
    }

    /**
     * Tests that HasMany associations are correctly eager loaded and results
     * correctly nested when multiple foreignKeys are used
     */
    #[DataProvider('strategiesProviderHasMany')]
    public function testHasManyEager(string $strategy): void
    {
        $table = $this->getTableLocator()->get('SiteAuthors');
        $table->hasMany('SiteArticles', [
            'propertyName' => 'articles',
            'strategy' => $strategy,
            'sort' => ['SiteArticles.id' => 'asc'],
            'foreignKey' => ['author_id', 'site_id'],
        ]);
        $query = new SelectQuery($table);

        $results = $query->select()
            ->contain('SiteArticles')
            ->enableHydration(false)
            ->toArray();
        $expected = [
            [
                'id' => 1,
                'name' => 'mark',
                'site_id' => 1,
                'articles' => [
                    [
                        'id' => 1,
                        'title' => 'First Article',
                        'body' => 'First Article Body',
                        'author_id' => 1,
                        'site_id' => 1,
                    ],
                ],
            ],
            [
                'id' => 2,
                'name' => 'juan',
                'site_id' => 2,
                'articles' => [],
            ],
            [
                'id' => 3,
                'name' => 'jose',
                'site_id' => 2,
                'articles' => [
                    [
                        'id' => 2,
                        'title' => 'Second Article',
                        'body' => 'Second Article Body',
                        'author_id' => 3,
                        'site_id' => 2,
                    ],
                ],
            ],
            [
                'id' => 4,
                'name' => 'andy',
                'site_id' => 1,
                'articles' => [],
            ],
        ];
        $this->assertEquals($expected, $results);

        $results = $query->setRepository($table)
            ->select()
            ->contain(['SiteArticles' => ['conditions' => ['SiteArticles.id' => 2]]])
            ->enableHydration(false)
            ->toArray();
        $expected[0]['articles'] = [];
        $this->assertEquals($expected, $results);
        $this->assertSame($table->getAssociation('SiteArticles')->getStrategy(), $strategy);
    }

    /**
     * Tests that a null in a composite binding key doesn't affect the other rows of a query with a limit
     */
    public function testHasManyEagerLimitWithNullBindingKeyPart(): void
    {
        $table = $this->getTableLocator()->get('SiteArticles');
        $table->hasMany('SiteAuthors', [
            'propertyName' => 'authors',
            'bindingKey' => ['author_id', 'site_id'],
            'foreignKey' => ['id', 'site_id'],
        ]);
        $table->updateAll(['author_id' => null], ['id' => 1]);

        $results = $table->find()
            ->contain('SiteAuthors')
            ->orderBy(['SiteArticles.id' => 'ASC'])
            ->limit(2)
            ->all()
            ->combine('id', fn($article) => array_column($article->authors, 'name'))
            ->toArray();
        $this->assertSame([1 => [], 2 => ['jose']], $results);
    }

    /**
     * Tests that BelongsToMany associations are correctly eager loaded when multiple
     * foreignKeys are used
     */
    #[DataProvider('strategiesProviderBelongsToMany')]
    public function testBelongsToManyEager(string $strategy): void
    {
        $articles = $this->getTableLocator()->get('SiteArticles');
        $tags = $this->getTableLocator()->get('SiteTags');
        $articles->belongsToMany('SiteTags', [
            'strategy' => $strategy,
            'targetTable' => $tags,
            'propertyName' => 'tags',
            'through' => 'SiteArticlesTags',
            'sort' => ['SiteTags.id' => 'asc'],
            'foreignKey' => ['article_id', 'site_id'],
            'targetForeignKey' => ['tag_id', 'site_id'],
        ]);
        $query = new SelectQuery($articles);

        $results = $query->select()->contain('SiteTags')->enableHydration(false)->toArray();
        $expected = [
            [
                'id' => 1,
                'author_id' => 1,
                'title' => 'First Article',
                'body' => 'First Article Body',
                'site_id' => 1,
                'tags' => [
                    [
                        'id' => 1,
                        'name' => 'tag1',
                        '_joinData' => ['article_id' => 1, 'tag_id' => 1, 'site_id' => 1],
                        'site_id' => 1,
                    ],
                    [
                        'id' => 3,
                        'name' => 'tag3',
                        '_joinData' => ['article_id' => 1, 'tag_id' => 3, 'site_id' => 1],
                        'site_id' => 1,
                    ],
                ],
            ],
            [
                'id' => 2,
                'title' => 'Second Article',
                'body' => 'Second Article Body',
                'author_id' => 3,
                'site_id' => 2,
                'tags' => [
                    [
                        'id' => 4,
                        'name' => 'tag4',
                        '_joinData' => ['article_id' => 2, 'tag_id' => 4, 'site_id' => 2],
                        'site_id' => 2,
                    ],
                ],
            ],
            [
                'id' => 3,
                'title' => 'Third Article',
                'body' => 'Third Article Body',
                'author_id' => 1,
                'site_id' => 2,
                'tags' => [],
            ],
            [
                'id' => 4,
                'title' => 'Fourth Article',
                'body' => 'Fourth Article Body',
                'author_id' => 3,
                'site_id' => 1,
                'tags' => [
                    [
                        'id' => 1,
                        'name' => 'tag1',
                        '_joinData' => ['article_id' => 4, 'tag_id' => 1, 'site_id' => 1],
                        'site_id' => 1,
                    ],
                ],
            ],
        ];
        $this->assertEquals($expected, $results);
        $this->assertSame($articles->getAssociation('SiteTags')->getStrategy(), $strategy);
    }

    /**
     * Tests loading belongsTo with composite keys
     */
    #[DataProvider('strategiesProviderBelongsTo')]
    public function testBelongsToEager(string $strategy): void
    {
        $table = $this->getTableLocator()->get('SiteArticles');
        $table->belongsTo('SiteAuthors', [
            'propertyName' => 'author',
            'strategy' => $strategy,
            'foreignKey' => ['author_id', 'site_id'],
        ]);
        $query = new SelectQuery($table);
        $results = $query->select()
            ->where(['SiteArticles.id IN' => [1, 2]])
            ->contain('SiteAuthors')
            ->enableHydration(false)
            ->toArray();
        $expected = [
            [
                'id' => 1,
                'author_id' => 1,
                'site_id' => 1,
                'title' => 'First Article',
                'body' => 'First Article Body',
                'author' => [
                    'id' => 1,
                    'name' => 'mark',
                    'site_id' => 1,
                ],
            ],
            [
                'id' => 2,
                'author_id' => 3,
                'site_id' => 2,
                'title' => 'Second Article',
                'body' => 'Second Article Body',
                'author' => [
                    'id' => 3,
                    'name' => 'jose',
                    'site_id' => 2,
                ],
            ],
        ];
        $this->assertEquals($expected, $results);
    }

    /**
     * Tests loading belongsTo with composite keys when a part of the foreign key is null
     */
    #[DataProvider('strategiesProviderBelongsTo')]
    public function testBelongsToEagerWithNullForeignKeyPart(string $strategy): void
    {
        $table = $this->getTableLocator()->get('SiteArticles');
        $table->belongsTo('SiteAuthors', [
            'propertyName' => 'author',
            'strategy' => $strategy,
            'foreignKey' => ['author_id', 'site_id'],
        ]);
        $table->updateAll(['author_id' => null], ['id' => 2]);

        $results = $table->find()
            ->where(['SiteArticles.id IN' => [1, 2]])
            ->contain('SiteAuthors')
            ->orderBy(['SiteArticles.id' => 'ASC'])
            ->all()
            ->combine('id', 'author.name')
            ->toArray();
        $this->assertSame([1 => 'mark', 2 => null], $results);

        $results = $table->find()
            ->where(['SiteArticles.id' => 2])
            ->contain('SiteAuthors')
            ->all()
            ->combine('id', 'author')
            ->toArray();
        $this->assertSame([2 => null], $results);
    }

    /**
     * Tests that a null in a composite foreign key isn't mixed up with an empty string in another row
     */
    #[DataProvider('strategiesProviderBelongsTo')]
    public function testBelongsToEagerWithNullAndEmptyForeignKeyPart(string $strategy): void
    {
        $table = $this->getTableLocator()->get('SiteArticles');
        $table->belongsTo('SiteAuthors', [
            'propertyName' => 'author',
            'strategy' => $strategy,
            'foreignKey' => ['title', 'site_id'],
            'bindingKey' => ['name', 'site_id'],
        ]);
        $table->SiteAuthors->updateAll(['name' => ''], ['id' => 1]);
        $table->updateAll(['title' => ''], ['id' => 1]);
        $table->updateAll(['title' => null], ['id' => 4]);

        $results = $table->find()
            ->where(['SiteArticles.id IN' => [1, 4]])
            ->contain('SiteAuthors')
            ->orderBy(['SiteArticles.id' => 'ASC'])
            ->all()
            ->combine('id', 'author.id')
            ->toArray();
        $this->assertSame([1 => 1, 4 => null], $results);
    }

    /**
     * Tests subquery eager loading with composite keys when the source query
     * preserves an ORDER BY alias in the reduced subquery select list.
     *
     * The join tuple must only use the composite binding key fields, not the
     * additional ORDER BY alias that is kept for deterministic limiting.
     */
    public function testHasManySubqueryCompositeKeysWithOrderAlias(): void
    {
        $this->skipIf(
            $this->connection->getDriver() instanceof Sqlserver,
            'SQL Server does not support ORDER BY on fields not included in GROUP BY',
        );

        $table = $this->getTableLocator()->get('SiteAuthors');
        $table->hasMany('SiteArticles', [
            'propertyName' => 'articles',
            'strategy' => 'subquery',
            'sort' => ['SiteArticles.id' => 'asc'],
            'foreignKey' => ['author_id', 'site_id'],
        ]);

        $query = $table->find();
        $results = $query
            ->select(['sort_key' => 'SiteAuthors.name'])
            ->enableAutoFields()
            ->contain('SiteArticles')
            ->orderBy(['sort_key' => 'ASC'])
            ->limit(2)
            ->enableHydration(false)
            ->toArray();

        $this->assertSame([4, 3], array_column($results, 'id'));
        $this->assertSame([1, 2], array_column($results, 'site_id'));
        $this->assertSame([], $results[0]['articles']);
        $this->assertCount(1, $results[1]['articles']);
        $this->assertSame(2, $results[1]['articles'][0]['id']);
    }

    /**
     * Tests belongsToMany subquery eager loading with composite keys when the
     * source query preserves an ORDER BY alias in the reduced subquery select list.
     *
     * The tuple join against the junction table must ignore preserved aliases and
     * compare only the composite foreign key pair.
     */
    public function testBelongsToManySubqueryCompositeKeysWithOrderAlias(): void
    {
        $this->skipIf(
            $this->connection->getDriver() instanceof Sqlserver,
            'SQL Server does not support ORDER BY on fields not included in GROUP BY',
        );

        $articles = $this->getTableLocator()->get('SiteArticles');
        $tags = $this->getTableLocator()->get('SiteTags');
        $articles->belongsToMany('SiteTags', [
            'strategy' => 'subquery',
            'targetTable' => $tags,
            'propertyName' => 'tags',
            'through' => 'SiteArticlesTags',
            'sort' => ['SiteTags.id' => 'asc'],
            'foreignKey' => ['article_id', 'site_id'],
            'targetForeignKey' => ['tag_id', 'site_id'],
        ]);

        $query = $articles->find();
        $results = $query
            ->select(['sort_key' => 'SiteArticles.title'])
            ->enableAutoFields()
            ->contain('SiteTags')
            ->orderBy(['sort_key' => 'ASC'])
            ->limit(2)
            ->enableHydration(false)
            ->toArray();

        $this->assertSame([1, 4], array_column($results, 'id'));
        $this->assertSame([1, 1], array_column($results, 'site_id'));
        $this->assertCount(2, $results[0]['tags']);
        $this->assertCount(1, $results[1]['tags']);
        $this->assertSame([1, 3], array_column($results[0]['tags'], 'id'));
        $this->assertSame([1], array_column($results[1]['tags'], 'id'));
    }

    /**
     * Tests subquery eager loading with composite keys when the source query
     * preserves a HAVING-referenced alias in the reduced subquery select list.
     *
     * The tuple join must still compare only the composite binding keys.
     */
    public function testHasManySubqueryCompositeKeysWithHavingAlias(): void
    {
        $this->skipIf(
            $this->connection->getDriver() instanceof Sqlserver,
            'Sql Server does not provide a portable LENGTH() function',
        );

        $table = $this->getTableLocator()->get('SiteAuthors');
        $table->hasMany('SiteArticles', [
            'propertyName' => 'articles',
            'strategy' => 'subquery',
            'sort' => ['SiteArticles.id' => 'asc'],
            'foreignKey' => ['author_id', 'site_id'],
        ]);

        $query = $table->find();
        $results = $query
            ->select(['name_length' => $query->func()->length(['SiteAuthors.name' => 'identifier'])])
            ->enableAutoFields()
            ->contain('SiteArticles')
            ->groupBy(['SiteAuthors.id', 'SiteAuthors.site_id'])
            ->having(['name_length >' => 3], ['name_length' => 'integer'])
            ->enableHydration(false)
            ->toArray();

        $this->assertCount(4, $results);
        $indexed = [];
        foreach ($results as $row) {
            $indexed[$row['id'] . ';' . $row['site_id']] = array_column($row['articles'], 'id');
        }
        $this->assertSame([1], $indexed['1;1']);
        $this->assertSame([], $indexed['2;2']);
        $this->assertSame([2], $indexed['3;2']);
        $this->assertSame([], $indexed['4;1']);
    }

    /**
     * Tests belongsToMany subquery eager loading with composite keys when the
     * source query preserves a HAVING-referenced alias in the reduced subquery select list.
     *
     * The tuple join against the junction table must ignore preserved aliases.
     */
    public function testBelongsToManySubqueryCompositeKeysWithHavingAlias(): void
    {
        $this->skipIf(
            $this->connection->getDriver() instanceof Sqlserver,
            'Sql Server does not provide a portable LENGTH() function',
        );

        $articles = $this->getTableLocator()->get('SiteArticles');
        $tags = $this->getTableLocator()->get('SiteTags');
        $articles->belongsToMany('SiteTags', [
            'strategy' => 'subquery',
            'targetTable' => $tags,
            'propertyName' => 'tags',
            'through' => 'SiteArticlesTags',
            'sort' => ['SiteTags.id' => 'asc'],
            'foreignKey' => ['article_id', 'site_id'],
            'targetForeignKey' => ['tag_id', 'site_id'],
        ]);

        $query = $articles->find();
        $results = $query
            ->select(['title_length' => $query->func()->length(['SiteArticles.title' => 'identifier'])])
            ->enableAutoFields()
            ->contain('SiteTags')
            ->groupBy(['SiteArticles.id', 'SiteArticles.site_id'])
            ->having(['title_length >' => 0], ['title_length' => 'integer'])
            ->enableHydration(false)
            ->toArray();

        $this->assertCount(4, $results);
        $indexed = [];
        foreach ($results as $row) {
            $indexed[$row['id'] . ';' . $row['site_id']] = array_column($row['tags'], 'id');
        }
        $this->assertSame([1, 3], $indexed['1;1']);
        $this->assertSame([4], $indexed['2;2']);
        $this->assertSame([], $indexed['3;2']);
        $this->assertSame([1], $indexed['4;1']);
    }

    /**
     * Tests loading hasOne with composite keys
     */
    #[DataProvider('strategiesProviderHasOne')]
    public function testHasOneEager(string $strategy): void
    {
        $table = $this->getTableLocator()->get('SiteAuthors');
        $table->hasOne('SiteArticles', [
            'propertyName' => 'first_article',
            'strategy' => $strategy,
            'foreignKey' => ['author_id', 'site_id'],
        ]);
        $query = new SelectQuery($table);
        $results = $query->select()
            ->where(['SiteAuthors.id IN' => [1, 3]])
            ->contain('SiteArticles')
            ->enableHydration(false)
            ->toArray();

        $expected = [
            [
                'id' => 1,
                'name' => 'mark',
                'site_id' => 1,
                'first_article' => [
                    'id' => 1,
                    'author_id' => 1,
                    'site_id' => 1,
                    'title' => 'First Article',
                    'body' => 'First Article Body',
                ],
            ],
            [
                'id' => 3,
                'name' => 'jose',
                'site_id' => 2,
                'first_article' => [
                    'id' => 2,
                    'author_id' => 3,
                    'site_id' => 2,
                    'title' => 'Second Article',
                    'body' => 'Second Article Body',
                ],
            ],
        ];
        $this->assertEquals($expected, $results);
    }

    /**
     * Tests that it is possible to insert a new row using the save method
     * if the entity has composite primary key
     */
    public function testSaveNewEntity(): void
    {
        $entity = new Entity([
            'id' => 5,
            'site_id' => 1,
            'title' => 'Fifth Article',
            'body' => 'Fifth Article Body',
            'author_id' => 3,
        ]);
        $table = $this->getTableLocator()->get('SiteArticles');
        $this->assertSame($entity, $table->save($entity));
        $this->assertEquals(5, $entity->id);

        $row = $table->find('all')->where(['id' => 5, 'site_id' => 1])->first();
        $this->assertEquals($entity->toArray(), $row->toArray());
    }

    /**
     * Tests that it is possible to insert a new row using the save method
     * if the entity has composite primary key
     */
    public function testSaveNewEntityMissingKey(): void
    {
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessage('Cannot insert row, some of the primary key values are missing. Got (5, ), expecting (id, site_id)');
        $entity = new Entity([
            'id' => 5,
            'title' => 'Fifth Article',
            'body' => 'Fifth Article Body',
            'author_id' => 3,
        ]);
        $table = $this->getTableLocator()->get('SiteArticles');
        $table->save($entity);
    }

    /**
     * Test simple delete with composite primary key
     */
    public function testDelete(): void
    {
        $table = $this->getTableLocator()->get('SiteAuthors');
        $table->save(new Entity(['id' => 1, 'site_id' => 2]));
        $entity = $table->get([1, 1]);
        $result = $table->delete($entity);
        $this->assertTrue($result);

        $this->assertSame(4, $table->find('all')->count());
        $this->assertEmpty($table->find()->where(['id' => 1, 'site_id' => 1])->first());
    }

    /**
     * Test delete with dependent records having composite keys
     */
    public function testDeleteDependent(): void
    {
        $table = $this->getTableLocator()->get('SiteAuthors');
        $table->hasMany('SiteArticles', [
            'foreignKey' => ['author_id', 'site_id'],
            'dependent' => true,
        ]);

        $entity = $table->get([3, 2]);
        $table->delete($entity);

        $query = $table->getAssociation('SiteArticles')->find('all', ...[
            'conditions' => [
                'author_id' => $entity->id,
                'site_id' => $entity->site_id,
            ],
        ]);
        $this->assertNull($query->all()->first(), 'Should not find any rows.');
    }

    /**
     * Test generating a list of entities from a list of composite ids
     */
    public function testOneGenerateBelongsToManyEntitiesFromIds(): void
    {
        $articles = $this->getTableLocator()->get('SiteArticles');
        $articles->setEntityClass(OpenArticleEntity::class);
        $tags = $this->getTableLocator()->get('SiteTags');
        $articles->belongsToMany('SiteTags', [
            'targetTable' => $tags,
            'propertyName' => 'tags',
            'through' => 'SiteArticlesTags',
            'foreignKey' => ['article_id', 'site_id'],
            'targetForeignKey' => ['tag_id', 'site_id'],
        ]);

        $data = [
            'title' => 'Haz tags',
            'body' => 'Some content here',
            'tags' => ['_ids' => [[1, 1], [2, 2], [3, 1]]],
        ];
        $marshall = new Marshaller($articles);
        $result = $marshall->one($data, ['associated' => ['SiteTags']]);

        $this->assertCount(3, $result->tags);
        $this->assertInstanceOf(Entity::class, $result->tags[0]);
        $this->assertInstanceOf(Entity::class, $result->tags[1]);
        $this->assertInstanceOf(Entity::class, $result->tags[2]);

        $data = [
            'title' => 'Haz tags',
            'body' => 'Some content here',
            'tags' => ['_ids' => [1, 2, 3]],
        ];
        $marshall = new Marshaller($articles);
        $result = $marshall->one($data, ['associated' => ['SiteTags']]);
        $this->assertEmpty($result->tags);
    }

    /**
     * Tests find('list') with composite keys
     */
    public function testFindListCompositeKeys(): void
    {
        $table = new Table([
            'table' => 'site_authors',
            'connection' => $this->connection,
        ]);
        $table->setDisplayField('name');
        $query = $table->find('list')
            ->enableHydration(false)
            ->orderBy('id');
        $expected = [
            '1;1' => 'mark',
            '2;2' => 'juan',
            '3;2' => 'jose',
            '4;1' => 'andy',
        ];
        $this->assertEquals($expected, $query->toArray());

        $table->setDisplayField(['name', 'site_id']);
        $query = $table->find('list')
            ->enableHydration(false)
            ->orderBy('id');
        $expected = [
            '1;1' => 'mark 1',
            '2;2' => 'juan 2',
            '3;2' => 'jose 2',
            '4;1' => 'andy 1',
        ];
        $this->assertEquals($expected, $query->toArray());

        $query = $table->find('list', groupField: ['site_id', 'site_id'])
            ->enableHydration(false)
            ->orderBy('id');
        $expected = [
            '1 1' => [
                '1;1' => 'mark 1',
                '4;1' => 'andy 1',
            ],
            '2 2' => [
                '2;2' => 'juan 2',
                '3;2' => 'jose 2',
            ],
        ];
        $this->assertEquals($expected, $query->toArray());
    }

    /**
     * Tests find('threaded') with composite keys
     */
    public function testFindThreadedCompositeKeys(): void
    {
        $table = $this->getTableLocator()->get('SiteAuthors');
        $query = new SelectQuery($table);

        $items = new ResultSetDecorator([
            ['id' => 1, 'name' => 'a', 'site_id' => 1, 'parent_id' => null],
            ['id' => 2, 'name' => 'a', 'site_id' => 2, 'parent_id' => null],
            ['id' => 3, 'name' => 'a', 'site_id' => 1, 'parent_id' => 1],
            ['id' => 4, 'name' => 'a', 'site_id' => 2, 'parent_id' => 2],
            ['id' => 5, 'name' => 'a', 'site_id' => 2, 'parent_id' => 4],
            ['id' => 6, 'name' => 'a', 'site_id' => 1, 'parent_id' => 2],
            ['id' => 7, 'name' => 'a', 'site_id' => 1, 'parent_id' => 3],
            ['id' => 8, 'name' => 'a', 'site_id' => 2, 'parent_id' => 4],
        ]);
        $query->find('threaded', parentField: ['parent_id', 'site_id']);
        $formatter = $query->getResultFormatters()[0];

        $expected = [
            [
                'id' => 1,
                'name' => 'a',
                'site_id' => 1,
                'parent_id' => null,
                'children' => [
                    [
                        'id' => 3,
                        'name' => 'a',
                        'site_id' => 1,
                        'parent_id' => 1,
                        'children' => [
                            [
                                'id' => 7,
                                'name' => 'a',
                                'site_id' => 1,
                                'parent_id' => 3,
                                'children' => [],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'id' => 2,
                'name' => 'a',
                'site_id' => 2,
                'parent_id' => null,
                'children' => [
                    [
                        'id' => 4,
                        'name' => 'a',
                        'site_id' => 2,
                        'parent_id' => 2,
                        'children' => [
                            [
                                'id' => 5,
                                'name' => 'a',
                                'site_id' => 2,
                                'parent_id' => 4,
                                'children' => [],
                            ],
                            [
                                'id' => 8,
                                'name' => 'a',
                                'site_id' => 2,
                                'parent_id' => 4,
                                'children' => [],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'id' => 6,
                'name' => 'a',
                'site_id' => 1,
                'parent_id' => 2,
                'children' => [],
            ],
        ];
        $this->assertEquals($expected, $formatter($items)->toArray());
    }

    /**
     * Tests that loadInto() is capable of handling composite primary keys
     */
    public function testLoadInto(): void
    {
        $table = $this->getTableLocator()->get('SiteAuthors');
        $table->hasMany('SiteArticles', [
            'foreignKey' => ['author_id', 'site_id'],
        ]);

        $author = $table->get([1, 1]);
        $result = $table->loadInto($author, ['SiteArticles']);
        $this->assertSame($author, $result);
        $this->assertNotEmpty($result->site_articles);

        $expected = $table->get([1, 1], ...['contain' => ['SiteArticles']]);
        $this->assertEquals($expected, $result);
    }

    /**
     * Tests that loadInto() is capable of handling composite primary keys
     * when loading belongsTo associations
     */
    public function testLoadIntoWithBelongsTo(): void
    {
        $table = $this->getTableLocator()->get('SiteArticles');
        $table->belongsTo('SiteAuthors', [
            'foreignKey' => ['author_id', 'site_id'],
        ]);

        $author = $table->get([2, 2]);
        $result = $table->loadInto($author, ['SiteAuthors']);
        $this->assertSame($author, $result);
        $this->assertNotEmpty($result->site_author);

        $expected = $table->get([2, 2], ...['contain' => ['SiteAuthors']]);
        $this->assertEquals($expected, $result);
    }

    /**
     * Tests that loadInto() is capable of handling composite primary keys
     * when loading into multiple entities
     */
    public function testLoadIntoMany(): void
    {
        $table = $this->getTableLocator()->get('SiteAuthors');
        $table->hasMany('SiteArticles', [
            'foreignKey' => ['author_id', 'site_id'],
        ]);

        /** @var \Cake\Datasource\EntityInterface[] $authors */
        $authors = $table->find()->toArray();
        $result = $table->loadInto($authors, ['SiteArticles']);

        foreach ($authors as $k => $v) {
            $this->assertSame($result[$k], $v);
        }

        /** @var \Cake\Datasource\EntityInterface[] $expected */
        $expected = $table->find('all', contain: ['SiteArticles'])->toArray();
        $this->assertEquals($expected, $result);
    }

    /**
     * Tests notMatching() with a belongsToMany association
     */
    public function testNotMatchingBelongsToMany(): void
    {
        $driver = $this->connection->getDriver();

        if ($driver instanceof Sqlserver) {
            $this->markTestSkipped('Sqlserver does not support the requirements of this test.');
        } elseif ($driver instanceof Sqlite) {
            $serverVersion = $driver->version();
            if (version_compare($serverVersion, '3.15.0', '<')) {
                $this->markTestSkipped("Sqlite ({$serverVersion}) does not support the requirements of this test.");
            }
        }

        $articles = $this->getTableLocator()->get('SiteArticles');
        $articles->belongsToMany('SiteTags', [
            'through' => 'SiteArticlesTags',
            'foreignKey' => ['article_id', 'site_id'],
            'targetForeignKey' => ['tag_id', 'site_id'],
        ]);

        $query = $articles->find()
            ->enableHydration(false)
            ->notMatching('SiteTags');

        $sql = $query->sql();
        $this->assertSame(2, substr_count($sql, 'IS NULL'), $sql);

        $expected = [
            [
                'id' => 3,
                'author_id' => 1,
                'site_id' => 2,
                'title' => 'Third Article',
                'body' => 'Third Article Body',
            ],
        ];

        $this->assertEquals($expected, $query->toArray());
    }

    /**
     * Helper method to skip tests when connection is SQLite.
     */
    public function skipIfSqlite(): void
    {
        $this->skipIf(
            $this->connection->getDriver() instanceof Sqlite,
            'SQLite does not support the requirements of this test.',
        );
    }
}
