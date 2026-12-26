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

use Cake\Database\Driver\Mysql;
use Cake\Database\Driver\Postgres;
use Cake\Database\Driver\Sqlserver;
use Cake\Database\Exception\DatabaseException;
use Cake\Database\Expression\ComparisonExpression;
use Cake\Database\Expression\QueryExpression;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\I18n\DateTime;
use Cake\Log\Engine\ArrayLog;
use Cake\ORM\Association;
use Cake\ORM\Entity;
use Cake\ORM\Query\SelectQuery;
use Cake\TestSuite\TestCase;
use DateTime as NativeDateTime;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use TestApp\Model\Table\ArticlesTable;
use TestApp\Model\Table\TagsTable;
use function Cake\Collection\collection;

/**
 * Contains regression test for the Query builder
 */
class QueryRegressionTest extends TestCase
{
    /**
     * Fixture to be used
     *
     * @var array<string>
     */
    protected array $fixtures = [
        'core.Articles',
        'core.Tags',
        'core.ArticlesTags',
        'core.Authors',
        'core.AuthorsTags',
        'core.Comments',
        'core.FeaturedTags',
        'core.Profiles',
        'core.SiteArticles',
        'core.SiteAuthors',
        'core.SpecialTags',
        'core.TagsTranslations',
        'core.Translates',
        'core.Users',
    ];

    /**
     * Test for https://github.com/cakephp/cakephp/issues/3087
     */
    public function testSelectTimestampColumn(): void
    {
        $table = $this->getTableLocator()->get('users');
        $user = $table->find()->where(['id' => 1])->first();
        $this->assertEquals(new DateTime('2007-03-17 01:16:23'), $user->created);
        $this->assertEquals(new DateTime('2007-03-17 01:18:31'), $user->updated);
    }

    /**
     * Tests that EagerLoader does not try to create queries for associations having no
     * keys to compare against
     */
    public function testEagerLoadingFromEmptyResults(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $table->belongsToMany('ArticlesTags');
        $results = $table->find()->where(['id >' => 100])->contain('ArticlesTags')->toArray();
        $this->assertEmpty($results);
    }

    /**
     * Tests that eagerloading associations with aliased fields works.
     */
    public function testEagerLoadingAliasedAssociationFields(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $table->belongsTo('Authors');
        $result = $table->find()
            ->contain(['Authors' => [
                'fields' => [
                    'id',
                    'Authors__aliased_name' => 'name',
                ],
            ]])
            ->where(['Articles.id' => 1])
            ->first();
        $this->assertInstanceOf(EntityInterface::class, $result);
        $this->assertInstanceOf(EntityInterface::class, $result->author);
        $this->assertSame('mariano', $result->author->aliased_name);
    }

    /**
     * Tests that eagerloading and hydration works for associations that have
     * different aliases in the association and targetTable
     */
    public function testEagerLoadingMismatchingAliasInBelongsTo(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $users = $this->getTableLocator()->get('Users');
        $table->belongsTo('Authors', [
            'targetTable' => $users,
            'foreignKey' => 'author_id',
        ]);
        $result = $table->find()->where(['Articles.id' => 1])->contain('Authors')->first();
        $this->assertInstanceOf(EntityInterface::class, $result);
        $this->assertInstanceOf(EntityInterface::class, $result->author);
        $this->assertSame('mariano', $result->author->username);
    }

    /**
     * Tests that eagerloading and hydration works for associations that have
     * different aliases in the association and targetTable
     */
    public function testEagerLoadingMismatchingAliasInHasOne(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $users = $this->getTableLocator()->get('Users');
        $users->hasOne('Posts', [
            'targetTable' => $articles,
            'foreignKey' => 'author_id',
        ]);
        $result = $users->find()->where(['Users.id' => 1])->contain('Posts')->first();
        $this->assertInstanceOf(EntityInterface::class, $result);
        $this->assertInstanceOf(EntityInterface::class, $result->post);
        $this->assertSame('First Article', $result->post->title);
    }

    /**
     * Tests that eagerloading belongsToMany with find list fails with a helpful message.
     */
    public function testEagerLoadingBelongsToManyList(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $table->belongsToMany('Tags', [
            'finder' => 'list',
        ]);

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessage('`_joinData` is missing from the belongsToMany results.');
        $table->find()->contain('Tags')->toArray();
    }

    /**
     * Tests that eagerloading and hydration works for associations that have
     * different aliases in the association and targetTable
     */
    public function testEagerLoadingNestedMatchingCalls(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsToMany('Tags');
        $tags = $this->getTableLocator()->get('Tags');
        $tags->belongsToMany('Authors');

        $query = $articles->find()
            ->matching('Tags', function ($q) {
                return $q->matching('Authors', function ($q) {
                    return $q->where(['Authors.name' => 'larry']);
                });
            });
        $this->assertSame(3, $query->count());

        $result = $query->first();
        $this->assertInstanceOf(EntityInterface::class, $result);
        $this->assertInstanceOf(EntityInterface::class, $result->_matchingData['Tags']);
        $this->assertInstanceOf(EntityInterface::class, $result->_matchingData['Authors']);
    }

    /**
     * Tests that duplicate aliases in contain() can be used, even when they would
     * naturally be attached to the query instead of eagerly loaded. What should
     * happen here is that One of the duplicates will be changed to be loaded using
     * an extra query, but yielding the same results
     */
    public function testDuplicateAttachableAliases(): void
    {
        $this->getTableLocator()->get('Stuff', ['table' => 'tags']);
        $this->getTableLocator()->get('Things', ['table' => 'articles_tags']);

        $table = $this->getTableLocator()->get('Articles');
        $table->belongsTo('Authors');
        $table->hasOne('Things', ['propertyName' => 'articles_tag']);
        $table->Authors->getTarget()->hasOne('Stuff', [
            'foreignKey' => 'id',
            'propertyName' => 'favorite_tag',
        ]);
        $table->Things->getTarget()->belongsTo('Stuff', [
            'foreignKey' => 'tag_id',
            'propertyName' => 'foo',
        ]);

        $results = $table->find()
            ->contain(['Authors.Stuff', 'Things.Stuff'])
            ->orderBy(['Articles.id' => 'ASC'])
            ->toArray();

        $this->assertCount(5, $results);
        $this->assertSame(1, $results[0]->articles_tag->foo->id);
        $this->assertSame(1, $results[0]->author->favorite_tag->id);
        $this->assertSame(2, $results[1]->articles_tag->foo->id);
        $this->assertSame(1, $results[2]->articles_tag->foo->id);
        $this->assertSame(3, $results[2]->author->favorite_tag->id);
        $this->assertSame(3, $results[3]->articles_tag->foo->id);
        $this->assertSame(3, $results[3]->author->favorite_tag->id);
    }

    /**
     * Test for https://github.com/cakephp/cakephp/issues/3410
     */
    public function testNullableTimeColumn(): void
    {
        $table = $this->getTableLocator()->get('users');
        $entity = $table->newEntity(['username' => 'derp', 'created' => null]);
        $this->assertSame($entity, $table->save($entity));
        $this->assertNull($entity->created);
    }

    /**
     * Test for https://github.com/cakephp/cakephp/issues/3626
     *
     * Checks that join data is actually created and not tried to be updated every time
     */
    public function testCreateJointData(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsToMany('Highlights', [
            'className' => TagsTable::class,
            'targetForeignKey' => 'tag_id',
            'through' => 'SpecialTags',
        ]);
        $entity = $articles->get(2);
        $data = [
            'id' => 2,
            'highlights' => [
                [
                    'name' => 'New Special Tag',
                    '_joinData' => ['highlighted' => true, 'highlighted_time' => '2014-06-01 10:10:00'],
                ],
            ],
        ];
        $entity = $articles->patchEntity($entity, $data, ['Highlights._joinData']);
        $articles->save($entity);
        $entity = $articles->get(2, ...['contain' => ['Highlights']]);
        $this->assertSame(4, $entity->highlights[0]->_joinData->tag_id);
        $this->assertSame('2014-06-01', $entity->highlights[0]->_joinData->highlighted_time->format('Y-m-d'));
    }

    /**
     * Tests that the junction table instance taken from both sides of a belongsToMany
     * relationship is actually the same object.
     */
    public function testReciprocalBelongsToMany(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $tags = $this->getTableLocator()->get('Tags');

        $articles->belongsToMany('Tags');
        $tags->belongsToMany('Articles');

        $left = $articles->Tags->junction();
        $right = $tags->Articles->junction();
        $this->assertSame($left, $right);
    }

    /**
     * Test for https://github.com/cakephp/cakephp/issues/4253
     *
     * Makes sure that the belongsToMany association is not overwritten with conflicting information
     * by any of the sides when the junction() function is invoked
     */
    public function testReciprocalBelongsToManyNoOverwrite(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $tags = $this->getTableLocator()->get('Tags');

        $articles->belongsToMany('Tags');
        $tags->belongsToMany('Articles');

        $sub = $articles->Tags->find()->select(['Tags.id'])->matching('Articles', function ($q) {
            return $q->where(['Articles.id' => 1]);
        });

        $query = $articles->Tags->find()->where(['Tags.id NOT IN' => $sub]);
        $this->assertSame(1, $query->count());
    }

    /**
     * Returns an array with the saving strategies for a belongsTo association
     */
    public static function strategyProvider(): array
    {
        return [
            ['append'],
            ['replace'],
        ];
    }

    /**
     * Test for https://github.com/cakephp/cakephp/issues/3677 and
     * https://github.com/cakephp/cakephp/issues/3714
     *
     * Checks that only relevant associations are passed when saving _joinData
     * Tests that _joinData can also save deeper associations
     *
     * @param string $strategy
     */
    #[DataProvider('strategyProvider')]
    public function testBelongsToManyDeepSave($strategy): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsToMany('Highlights', [
            'className' => TagsTable::class,
            'targetForeignKey' => 'tag_id',
            'through' => 'SpecialTags',
            'saveStrategy' => $strategy,
        ]);
        $articles->Highlights->junction()->belongsTo('Authors');
        $articles->Highlights->associations()->remove('Authors');
        $articles->Highlights->hasOne('Authors', [
            'foreignKey' => 'id',
        ]);
        $entity = $articles->get(2, ...['contain' => ['Highlights']]);

        $data = [
            'highlights' => [
                [
                    'name' => 'New Special Tag',
                    '_joinData' => [
                        'highlighted' => true,
                        'highlighted_time' => '2014-06-01 10:10:00',
                        'author' => [
                            'name' => 'mariano',
                        ],
                    ],
                    'author' => ['name' => 'mark'],
                ],
            ],
        ];
        $options = [
            'associated' => [
                'Highlights._joinData.Authors', 'Highlights.Authors',
            ],
        ];
        $entity = $articles->patchEntity($entity, $data, $options);
        $articles->save($entity, $options);
        $entity = $articles->get(2, ...[
            'contain' => [
                'SpecialTags' => ['sort' => ['SpecialTags.id' => 'ASC']],
                'SpecialTags.Authors',
                'Highlights.Authors',
            ],
        ]);
        $this->assertSame('mark', end($entity->highlights)->author->name);

        $lastTag = end($entity->special_tags);
        $this->assertTrue($lastTag->highlighted);
        $this->assertSame('2014-06-01 10:10:00', $lastTag->highlighted_time->format('Y-m-d H:i:s'));
        $this->assertSame('mariano', $lastTag->author->name);
    }

    /**
     * Tests that no exceptions are generated because of ambiguous column names in queries
     * during a  save operation
     *
     * @see https://github.com/cakephp/cakephp/issues/3803
     */
    public function testSaveWithCallbacks(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsTo('Authors');

        $articles->getEventManager()->on('Model.beforeFind', function (EventInterface $event, $query) {
            return $query->contain('Authors');
        });

        $article = $articles->newEmptyEntity();
        $article->title = 'Foo';
        $article->body = 'Bar';
        $this->assertSame($article, $articles->save($article));
    }

    /**
     * Test that save() works with entities containing expressions
     * as properties.
     */
    public function testSaveWithExpressionProperty(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $article = $articles->newEmptyEntity();
        $article->title = new QueryExpression("SELECT 'jose'");
        $this->assertSame($article, $articles->save($article));
    }

    /**
     * Tests that whe saving deep associations for a belongsToMany property,
     * data is not removed because of excessive associations filtering.
     *
     * @see https://github.com/cakephp/cakephp/issues/4009
     */
    public function testBelongsToManyDeepSave2(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsToMany('Highlights', [
            'className' => TagsTable::class,
            'targetForeignKey' => 'tag_id',
            'through' => 'SpecialTags',
        ]);
        $articles->Highlights->hasMany('TopArticles', [
            'className' => ArticlesTable::class,
            'foreignKey' => 'author_id',
        ]);
        $entity = $articles->get(2, ...['contain' => ['Highlights']]);

        $data = [
            'highlights' => [
                [
                    'name' => 'New Special Tag',
                    '_joinData' => [
                        'highlighted' => true,
                        'highlighted_time' => '2014-06-01 10:10:00',
                    ],
                    'top_articles' => [
                        ['title' => 'First top article'],
                        ['title' => 'Second top article'],
                    ],
                ],
            ],
        ];
        $options = [
            'associated' => [
                'Highlights._joinData', 'Highlights.TopArticles',
            ],
        ];
        $entity = $articles->patchEntity($entity, $data, $options);
        $articles->save($entity, $options);
        $entity = $articles->get(2, ...[
            'contain' => [
                'Highlights.TopArticles',
            ],
        ]);
        $highlights = $entity->highlights[0];
        $this->assertSame('First top article', $highlights->top_articles[0]->title);
        $this->assertSame('Second top article', $highlights->top_articles[1]->title);
        $this->assertEquals(
            new DateTime('2014-06-01 10:10:00'),
            $highlights->_joinData->highlighted_time,
        );
    }

    /**
     * An integration test that spot checks that associations use the
     * correct alias names to generate queries.
     */
    public function testPluginAssociationQueryGeneration(): void
    {
        $this->loadPlugins(['TestPlugin']);
        $articles = $this->getTableLocator()->get('Articles');
        $articles->hasMany('TestPlugin.Comments');
        $articles->belongsTo('TestPlugin.Authors');

        $result = $articles->find()
            ->where(['Articles.id' => 2])
            ->contain(['Comments', 'Authors'])
            ->first();

        $this->assertNotEmpty(
            $result->comments[0]->id,
            'No SQL error and comment exists.',
        );
        $this->assertNotEmpty(
            $result->author->id,
            'No SQL error and author exists.',
        );
        $this->clearPlugins();
    }

    /**
     * Tests that loading associations having the same alias in the
     * joinable associations chain is not sensitive to the order in which
     * the associations are selected.
     *
     * @see https://github.com/cakephp/cakephp/issues/4454
     */
    public function testAssociationChainOrder(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsTo('Authors');
        $articles->hasOne('ArticlesTags');

        $articlesTags = $this->getTableLocator()->get('ArticlesTags');
        $articlesTags->belongsTo('Authors', [
            'foreignKey' => 'tag_id',
        ]);

        $resultA = $articles->find()
            ->contain(['ArticlesTags.Authors', 'Authors'])
            ->first();

        $resultB = $articles->find()
            ->contain(['Authors', 'ArticlesTags.Authors'])
            ->first();

        $this->assertEquals($resultA->author, $resultB->author);
        $this->assertEquals($resultA->articles_tag, $resultB->articles_tag);
        $this->assertNotEmpty($resultA->author);
        $this->assertNotEmpty($resultA->articles_tag->author);
    }

    /**
     * Test that offset/limit are elided from subquery loads.
     */
    public function testAssociationSubQueryNoOffset(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $table->addBehavior('Translate', ['fields' => ['title', 'body']]);
        $table->getBehavior('Translate')->setLocale('eng');
        $query = $table->find('translations')
            ->orderBy(['Articles.id' => 'ASC'])
            ->limit(10)
            ->offset(1);
        $result = $query->toArray();
        $this->assertCount(2, $result);
    }

    /**
     * Tests that using the subquery strategy in a deep association returns the right results
     *
     * @see https://github.com/cakephp/cakephp/issues/4484
     */
    public function testDeepBelongsToManySubqueryStrategy(): void
    {
        $table = $this->getTableLocator()->get('Authors');
        $table->hasMany('Articles');
        $table->Articles->belongsToMany('Tags', [
            'strategy' => 'subquery',
        ]);

        $result = $table->find()->contain(['Articles.Tags'])->toArray();

        $this->assertEquals(
            ['tag1', 'tag3'],
            collection($result[2]->articles[0]->tags)->sortBy('name')->extract('name')->toArray(),
        );
    }

    /**
     * Tests that using the subquery strategy in a deep association returns the right results
     *
     * @see https://github.com/cakephp/cakephp/issues/5769
     */
    public function testDeepBelongsToManySubqueryStrategy2(): void
    {
        $table = $this->getTableLocator()->get('Authors');
        $table->hasMany('Articles');
        $table->Articles->belongsToMany('Tags', [
            'strategy' => 'subquery',
        ]);
        $table->belongsToMany('Tags', [
            'strategy' => 'subquery',
        ]);
        $table->Articles->belongsTo('Authors');

        $result = $table->Articles->find()
            ->where(['Authors.id >' => 1])
            ->contain(['Authors.Tags'])
            ->toArray();
        $this->assertEquals(
            ['tag1', 'tag2'],
            collection($result[0]->author->tags)->extract('name')->toArray(),
        );
        $this->assertSame(3, $result[0]->author->id);
    }

    /**
     * Tests that finding on a table with a primary key other than `id` will work
     * seamlessly with either select or subquery.
     *
     * @see https://github.com/cakephp/cakephp/issues/6781
     */
    public function testDeepHasManyEitherStrategy(): void
    {
        $tags = $this->getTableLocator()->get('Tags');

        $this->skipIf(
            $tags->getConnection()->getDriver() instanceof Sqlserver,
            'SQL server is temporarily weird in this test, will investigate later',
        );
        $tags = $this->getTableLocator()->get('Tags');
        $featuredTags = $this->getTableLocator()->get('FeaturedTags');
        $featuredTags->belongsTo('Tags');

        $tags->hasMany('TagsTranslations', [
            'foreignKey' => 'id',
            'strategy' => 'select',
        ]);
        $findViaSelect = $featuredTags
            ->find()
            ->where(['FeaturedTags.tag_id' => 2])
            ->contain('Tags.TagsTranslations')
            ->all();

        $tags->TagsTranslations->setStrategy('subquery');
        $findViaSubquery = $featuredTags
            ->find()
            ->where(['FeaturedTags.tag_id' => 2])
            ->contain('Tags.TagsTranslations')
            ->all();

        $expected = [2 => 'tag 2 translated into en_us'];

        $this->assertEquals($expected, $findViaSelect->combine('tag_id', 'tag.tags_translations.0.name')->toArray());
        $this->assertEquals($expected, $findViaSubquery->combine('tag_id', 'tag.tags_translations.0.name')->toArray());
    }

    /**
     * Tests that getting the count of a query having containments return
     * the correct results
     *
     * @see https://github.com/cakephp/cakephp/issues/4511
     */
    public function testCountWithContain(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $table->belongsTo('Authors', ['joinType' => 'inner']);
        $count = $table
            ->find()
            ->contain(['Authors' => function ($q) {
                return $q->where(['Authors.id' => 1]);
            }])
            ->count();
        $this->assertSame(2, $count);
    }

    /**
     * Tests that getting the count of a query with bind is correct
     *
     * @see https://github.com/cakephp/cakephp/issues/8466
     */
    public function testCountWithBind(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $query = $table
            ->find()
            ->select(['title', 'id'])
            ->where('title LIKE :val')
            ->groupBy(['id', 'title'])
            ->bind(':val', '%Second%');
        $count = $query->count();
        $this->assertSame(1, $count);
    }

    /**
     * Test count() with inner join containments.
     */
    public function testCountWithInnerJoinContain(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $table->belongsTo('Authors')->setJoinType('INNER');

        $result = $table->save($table->newEntity([
            'author_id' => null,
            'title' => 'title',
            'body' => 'body',
            'published' => 'Y',
        ]));
        $this->assertNotFalse($result);

        $table->getEventManager()
            ->on('Model.beforeFind', function (EventInterface $event, $query): void {
                $query->contain(['Authors']);
            });

        $count = $table->find()->count();
        $this->assertSame(3, $count);
    }

    /**
     * Tests that bind in subqueries works.
     */
    public function testSubqueryBind(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $sub = $table->find()
            ->select(['id'])
            ->where('title LIKE :val')
            ->bind(':val', 'Second %');

        $query = $table
            ->find()
            ->select(['title'])
            ->where(['id NOT IN' => $sub]);
        $result = $query->toArray();
        $this->assertCount(2, $result);
        $this->assertSame('First Article', $result[0]->title);
        $this->assertSame('Third Article', $result[1]->title);
    }

    /**
     * Test that deep containments don't generate empty entities for
     * intermediary relations.
     */
    public function testContainNoEmptyAssociatedObjects(): void
    {
        $comments = $this->getTableLocator()->get('Comments');
        $comments->belongsTo('Users');
        $users = $this->getTableLocator()->get('Users');
        $users->hasMany('Articles', [
            'foreignKey' => 'author_id',
        ]);

        $comments->updateAll(['user_id' => 99], ['id' => 1]);

        $result = $comments->find()
            ->contain(['Users'])
            ->where(['Comments.id' => 1])
            ->first();
        $this->assertNull($result->user, 'No record should be null.');

        $result = $comments->find()
            ->contain(['Users', 'Users.Articles'])
            ->where(['Comments.id' => 1])
            ->first();
        $this->assertNull($result->user, 'No record should be null.');
    }

    /**
     * Tests that using a comparison expression inside an OR condition works
     *
     * @see https://github.com/cakephp/cakephp/issues/5081
     */
    public function testOrConditionsWithExpression(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $query = $table->find();
        $query->where([
            'OR' => [
                new ComparisonExpression('id', 1, 'integer', '>'),
                new ComparisonExpression('id', 3, 'integer', '<'),
            ],
        ]);

        $results = $query->toArray();
        $this->assertCount(3, $results);
    }

    /**
     * Tests that calling count on a query having a union works correctly
     *
     * @see https://github.com/cakephp/cakephp/issues/5107
     */
    public function testCountWithUnionQuery(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $query = $table->find()->where(['id' => 1]);
        $query2 = $table->find()->where(['id' => 2]);
        $query->union($query2);
        $this->assertSame(2, $query->count());
    }

    /**
     * Integration test when selecting no fields on the primary table.
     */
    public function testSelectNoFieldsOnPrimaryAlias(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $table->belongsTo('Users');
        $query = $table->find()
            ->select(['Users__id' => 'id']);
        $results = $query->toArray();
        $this->assertCount(3, $results);
    }

    /**
     * Test selecting with aliased aggregates and identifier quoting
     * does not emit notice errors.
     *
     * @see https://github.com/cakephp/cakephp/issues/12766
     */
    public function testAliasedAggregateFieldTypeConversionSafe(): void
    {
        $articles = $this->getTableLocator()->get('Articles');

        $driver = $articles->getConnection()->getDriver();
        $restore = $driver->isAutoQuotingEnabled();

        $driver->enableAutoQuoting(true);
        $query = $articles->find();
        $query->select([
            'sumUsers' => $articles->find()->func()->sum('author_id'),
        ]);
        $driver->enableAutoQuoting($restore);

        $result = $query->execute()->fetchAll('assoc');
        $this->assertArrayHasKey('sumUsers', $result[0]);
    }

    /**
     * Tests that calling first on the query results will not remove all other results
     * from the set.
     */
    public function testFirstOnResultSet(): void
    {
        $results = $this->getTableLocator()->get('Articles')->find()->all();
        $this->assertCount(3, $results);
        $this->assertInstanceOf(EntityInterface::class, $results->first());
        $this->assertCount(3, $results->toArray());
    }

    /**
     * Checks that matching and contain can be called for the same belongsTo association
     *
     * @see https://github.com/cakephp/cakephp/issues/5463
     */
    public function testFindMatchingAndContain(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $table->belongsTo('Authors');
        $article = $table->find()
            ->contain('Authors')
            ->matching('Authors', function ($q) {
                return $q->where(['Authors.id' => 1]);
            })
            ->first();
        $this->assertNotNull($article->author);
        $this->assertEquals($article->author, $article->_matchingData['Authors']);
    }

    /**
     * Checks that matching and contain can be called for the same belongsTo association
     *
     * @see https://github.com/cakephp/cakephp/issues/5463
     */
    public function testFindMatchingAndContainWithSubquery(): void
    {
        $table = $this->getTableLocator()->get('authors');
        $table->hasMany('articles', ['strategy' => 'subquery']);
        $table->articles->belongsToMany('tags');

        $result = $table->find()
            ->matching('articles.tags', function ($q) {
                return $q->where(['tags.id' => 2]);
            })
            ->contain('articles');

        $this->assertCount(2, $result->first()->articles);
    }

    /**
     * Tests that matching does not overwrite associations in contain
     *
     * @see https://github.com/cakephp/cakephp/issues/5584
     */
    public function testFindMatchingOverwrite(): void
    {
        $comments = $this->getTableLocator()->get('Comments');
        $comments->belongsTo('Articles');

        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsToMany('Tags');

        $result = $comments
            ->find()
            ->matching('Articles.Tags', function ($q) {
                return $q->where(['Tags.id' => 2]);
            })
            ->contain('Articles')
            ->first();

        $this->assertSame(1, $result->id);
        $this->assertSame(1, $result->_matchingData['Articles']->id);
        $this->assertSame(2, $result->_matchingData['Tags']->id);
        $this->assertNotNull($result->article);
        $this->assertEquals($result->article, $result->_matchingData['Articles']);
    }

    /**
     * Tests that matching does not overwrite associations in contain
     *
     * @see https://github.com/cakephp/cakephp/issues/5584
     */
    public function testFindMatchingOverwrite2(): void
    {
        $comments = $this->getTableLocator()->get('Comments');
        $comments->belongsTo('Articles');

        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsTo('Authors');
        $articles->belongsToMany('Tags');

        $result = $comments
            ->find()
            ->matching('Articles.Tags', function ($q) {
                return $q->where(['Tags.id' => 2]);
            })
            ->contain('Articles.Authors')
            ->first();

        $this->assertNotNull($result->article->author);
    }

    /**
     * Tests that trying to contain an inexistent association
     * throws an exception and not a fatal error.
     */
    public function testQueryNotFatalError(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $comments = $this->getTableLocator()->get('Comments');
        $comments->find()->contain('Deprs')->all();
    }

    /**
     * Tests that using matching and contain on belongsTo associations
     * works correctly.
     *
     * @see https://github.com/cakephp/cakephp/issues/5721
     */
    public function testFindMatchingWithContain(): void
    {
        $comments = $this->getTableLocator()->get('Comments');
        $comments->belongsTo('Articles');
        $comments->belongsTo('Users');

        $result = $comments->find()
            ->contain(['Articles', 'Users'])
            ->matching('Articles', function ($q) {
                return $q->where(['Articles.id >=' => 1]);
            })
            ->matching('Users', function ($q) {
                return $q->where(['Users.id >=' => 1]);
            })
            ->orderBy(['Comments.id' => 'ASC'])
            ->first();
        $this->assertInstanceOf(Entity::class, $result->article);
        $this->assertInstanceOf(Entity::class, $result->user);
        $this->assertSame(2, $result->user->id);
        $this->assertSame(1, $result->article->id);
    }

    /**
     * Tests that HasMany associations don't use duplicate PK values.
     */
    public function testHasManyEagerLoadingUniqueKey(): void
    {
        $table = $this->getTableLocator()->get('ArticlesTags');
        $table->belongsTo('Articles', [
            'strategy' => 'select',
        ]);

        $result = $table->find()
            ->contain(['Articles' => function ($q) {
                $result = $q->sql();
                $this->assertStringNotContainsString(':c2', $result, 'Only 2 bindings as there are only 2 rows.');
                $this->assertStringNotContainsString(':c3', $result, 'Only 2 bindings as there are only 2 rows.');

                return $q;
            }])
            ->toArray();
        $this->assertNotEmpty($result[0]->article);
    }

    /**
     * Tests that using contain but selecting no fields from the association
     * does not trigger any errors and fetches the right results.
     *
     * @see https://github.com/cakephp/cakephp/issues/6214
     */
    public function testContainWithNoFields(): void
    {
        $table = $this->getTableLocator()->get('Comments');
        $table->belongsTo('Users');
        $results = $table->find()
            ->select(['Comments.id', 'Comments.user_id'])
            ->contain(['Users'])
            ->where(['Users.id' => 1])
            ->all()
            ->combine('id', 'user_id');

        $this->assertEquals([3 => 1, 4 => 1, 5 => 1], $results->toArray());
    }

    /**
     * Tests that find() and contained associations using computed fields doesn't error out.
     *
     * @see https://github.com/cakephp/cakephp/issues/9326
     */
    public function testContainWithComputedField(): void
    {
        $table = $this->getTableLocator()->get('Users');
        $table->hasMany('Comments');

        $query = $table->find()->contain([
            'Comments' => function ($q) {
                return $q->select([
                    'concat' => $q->func()->concat(['red', 'blue']),
                    'user_id',
                ]);
            }])
            ->where(['Users.id' => 2]);

        $results = $query->toArray();
        $this->assertCount(1, $results);
        $this->assertSame('redblue', $results[0]->comments[0]->concat);
    }

    /**
     * Tests that using matching and selecting no fields for that association
     * will no trigger any errors and fetch the right results
     *
     * @see https://github.com/cakephp/cakephp/issues/6223
     */
    public function testMatchingWithNoFields(): void
    {
        $table = $this->getTableLocator()->get('Users');
        $table->hasMany('Comments');
        $results = $table->find()
            ->select(['Users.id'])
            ->matching('Comments', function ($q) {
                return $q->where(['Comments.id' => 1]);
            })
            ->all()
            ->extract('id')
            ->toList();
        $this->assertEquals([2], $results);
    }

    /**
     * Test that empty conditions in a matching clause don't cause errors.
     */
    public function testMatchingEmptyQuery(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $table->belongsToMany('Tags');

        $rows = $table->find()
            ->matching('Tags', function ($q) {
                return $q->where([]);
            })
            ->all();
        $this->assertNotEmpty($rows);

        $rows = $table->find()
            ->matching('Tags', function ($q) {
                return $q->where(null);
            })
            ->all();
        $this->assertNotEmpty($rows);
    }

    /**
     * Tests that using a subquery as part of an expression will not make invalid SQL
     */
    public function testSubqueryInSelectExpression(): void
    {
        $table = $this->getTableLocator()->get('Comments');
        $ratio = $table->find()
            ->select(function ($query) use ($table): array {
                $allCommentsCount = $table->find()->select($query->func()->count('*'));
                $countToFloat = $query->expr([$query->func()->count('*'), '1.0'])->setConjunction('*');

                return [
                    'ratio' => $query
                        ->expr($countToFloat)
                        ->add($allCommentsCount)
                        ->setConjunction('/'),
                ];
            })
            ->where(['user_id' => 1])
            ->first()
            ->ratio;
        $this->assertSame(0.5, (float)$ratio);
    }

    /**
     * Tests calling contain in a nested closure
     *
     * @see https://github.com/cakephp/cakephp/issues/7591
     */
    public function testContainInNestedClosure(): void
    {
        $table = $this->getTableLocator()->get('Comments');
        $table->belongsTo('Articles');
        $table->Articles->belongsTo('Authors');
        $table->Articles->Authors->belongsToMany('Tags');

        $query = $table->find()->where(['Comments.id' => 5])->contain(['Articles' => function ($q) {
            return $q->contain(['Authors' => function ($q) {
                return $q->contain('Tags');
            }]);
        }]);
        $this->assertCount(2, $query->first()->article->author->tags);
    }

    /**
     * Test that the typemaps used in function expressions
     * create the correct results.
     */
    public function testTypemapInFunctions(): void
    {
        $table = $this->getTableLocator()->get('Comments');
        $table->updateAll(['published' => null], ['1 = 1']);
        $query = $table->find();
        $query->select([
            'id',
            'coalesced' => $query->func()->coalesce(
                ['published' => 'identifier', -1],
                ['integer'],
            ),
        ]);
        $result = $query->all()->first();
        $this->assertSame(
            -1,
            $result['coalesced'],
            'Output values for functions should be casted',
        );
    }

    /**
     * Test that the typemaps used in function expressions
     * create the correct results.
     */
    public function testTypemapInFunctions2(): void
    {
        $table = $this->getTableLocator()->get('Comments');
        $query = $table->find();
        $query->select([
            'max' => $query->func()->max('created', ['datetime']),
        ]);
        $result = $query->all()->first();
        $this->assertEquals(new DateTime('2007-03-18 10:55:23'), $result['max']);
    }

    /**
     * Test that the type specified in function expressions takes priority over
     * default types set for columns.
     *
     * @see https://github.com/cakephp/cakephp/issues/13049
     */
    public function testTypemapInFunctions3(): void
    {
        $table = $this->getTableLocator()->get('Comments');
        $query = $table->find();

        $result = $query->select(['id' => $query->func()->min('id')])
            ->first();
        $this->assertSame(1.0, $result['id']);

        $query = $table->find();
        $result = $query->select(['id' => $query->func()->min('id', ['boolean'])])
            ->first();
        $this->assertTrue($result['id']);
    }

    /**
     * Test that contain queries map types correctly.
     */
    public function testBooleanConditionsInContain(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $table->belongsToMany('Tags', [
            'through' => 'SpecialTags',
        ]);
        $query = $table->find()
            ->contain(['Tags' => function ($q) {
                return $q->where(['SpecialTags.highlighted_time >' => new DateTime('2014-06-01 00:00:00')]);
            }])
            ->where(['Articles.id' => 2]);

        $result = $query->first();
        $this->assertSame(2, $result->id);
        $this->assertNotEmpty($result->tags, 'Missing tags');
        $this->assertNotEmpty($result->tags[0]->_joinData, 'Missing join data');
    }

    /**
     * Test that contain queries map types correctly.
     */
    public function testComplexTypesInJoinedWhere(): void
    {
        $table = $this->getTableLocator()->get('Users');
        $table->hasOne('Comments');
        $query = $table->find()
            ->contain('Comments')
            ->where([
                'Comments.updated >' => new NativeDateTime('2007-03-18 10:55:00'),
            ]);

        $result = $query->first();
        $this->assertNotEmpty($result);
        $this->assertInstanceOf(DateTime::class, $result->comment->updated);
    }

    /**
     * Test that nested contain queries map types correctly.
     */
    public function testComplexNestedTypesInJoinedWhere(): void
    {
        $table = $this->getTableLocator()->get('Users');
        $table->hasOne('Comments');
        $table->Comments->belongsTo('Articles');
        $table->Comments->Articles->belongsTo('Authors', [
            'className' => 'Users',
        ]);

        $query = $table->find()
            ->contain('Comments.Articles.Authors')
            ->where([
                'Authors.created >' => new NativeDateTime('2007-03-17 01:16:00'),
            ]);

        $result = $query->first();
        $this->assertNotEmpty($result);
        $this->assertInstanceOf(DateTime::class, $result->comment->article->author->updated);
    }

    /**
     * Test that matching queries map types correctly.
     */
    public function testComplexTypesInJoinedWhereWithMatching(): void
    {
        $table = $this->getTableLocator()->get('Users');
        $table->hasOne('Comments');
        $table->Comments->belongsTo('Articles');
        $table->Comments->Articles->belongsTo('Authors', [
            'className' => 'Users',
        ]);

        $query = $table->find()
            ->matching('Comments')
            ->where([
                'Comments.updated >' => new NativeDateTime('2007-03-18 10:55:00'),
            ]);

        $result = $query->first();
        $this->assertNotEmpty($result);
        $this->assertInstanceOf(DateTime::class, $result->_matchingData['Comments']->updated);

        $query = $table->find()
            ->matching('Comments.Articles.Authors')
            ->where([
                'Authors.created >' => new NativeDateTime('2007-03-17 01:16:00'),
            ]);

        $result = $query->first();
        $this->assertNotEmpty($result);
        $this->assertInstanceOf(DateTime::class, $result->_matchingData['Authors']->updated);
    }

    /**
     * Test that notMatching queries map types correctly.
     */
    public function testComplexTypesInJoinedWhereWithNotMatching(): void
    {
        $Tags = $this->getTableLocator()->get('Tags');
        $Tags->belongsToMany('Articles');

        $query = $Tags->find()
            ->notMatching('Articles', function ($q) {
                return $q ->where(['ArticlesTags.tag_id !=' => 3 ]);
            })
            ->where([
                'Tags.created <' => new NativeDateTime('2016-01-02 00:00:00'),
            ]);

        $result = $query->first();
        $this->assertNotEmpty($result);
        $this->assertSame(3, $result->id);
        $this->assertInstanceOf(DateTime::class, $result->created);
    }

    /**
     * Test that innerJoinWith queries map types correctly.
     */
    public function testComplexTypesInJoinedWhereWithInnerJoinWith(): void
    {
        $table = $this->getTableLocator()->get('Users');
        $table->hasOne('Comments');
        $table->Comments->belongsTo('Articles');
        $table->Comments->Articles->belongsTo('Authors', [
            'className' => 'Users',
        ]);

        $query = $table->find()
            ->innerJoinWith('Comments')
            ->where([
                'Comments.updated >' => new NativeDateTime('2007-03-18 10:55:00'),
            ]);

        $result = $query->first();
        $this->assertNotEmpty($result);
        $this->assertInstanceOf(DateTime::class, $result->updated);

        $query = $table->find()
            ->innerJoinWith('Comments.Articles.Authors')
            ->where([
                'Authors.created >' => new NativeDateTime('2007-03-17 01:16:00'),
            ]);

        $result = $query->first();
        $this->assertNotEmpty($result);
        $this->assertInstanceOf(DateTime::class, $result->updated);
    }

    /**
     * Test that leftJoinWith queries map types correctly.
     */
    public function testComplexTypesInJoinedWhereWithLeftJoinWith(): void
    {
        $table = $this->getTableLocator()->get('Users');
        $table->hasOne('Comments');
        $table->Comments->belongsTo('Articles');
        $table->Comments->Articles->belongsTo('Authors', [
            'className' => 'Users',
        ]);

        $query = $table->find()
            ->leftJoinWith('Comments')
            ->where([
                'Comments.updated >' => new NativeDateTime('2007-03-18 10:55:00'),
            ]);

        $result = $query->first();
        $this->assertNotEmpty($result);
        $this->assertInstanceOf(DateTime::class, $result->updated);

        $query = $table->find()
            ->leftJoinWith('Comments.Articles.Authors')
            ->where([
                'Authors.created >' => new NativeDateTime('2007-03-17 01:16:00'),
            ]);

        $result = $query->first();
        $this->assertNotEmpty($result);
        $this->assertInstanceOf(DateTime::class, $result->updated);
    }

    /**
     * Tests that it is possible to contain to fetch
     * associations off of a junction table.
     */
    public function testBelongsToManyJoinDataAssociation(): void
    {
        $articles = $this->getTableLocator()->get('Articles');

        $tags = $this->getTableLocator()->get('Tags');
        $tags->hasMany('SpecialTags');

        $specialTags = $this->getTableLocator()->get('SpecialTags');
        $specialTags->belongsTo('Authors');
        $specialTags->belongsTo('Articles');
        $specialTags->belongsTo('Tags');

        $articles->belongsToMany('Tags', [
            'through' => $specialTags,
        ]);
        $query = $articles->find()
            ->contain(['Tags', 'Tags.SpecialTags.Authors'])
            ->where(['Articles.id' => 1]);
        $result = $query->first();
        $this->assertNotEmpty($result->tags, 'Missing tags');
        $this->assertNotEmpty($result->tags[0], 'Missing first tag');
        $this->assertNotEmpty($result->tags[0]->_joinData, 'Missing _joinData');
        $this->assertNotEmpty($result->tags[0]->special_tags[0]->author, 'Missing author on _joinData');
    }

    /**
     * Tests that it is possible to use matching with dot notation
     * even when part of the part of the path in the dot notation is
     * shared for two different calls
     */
    public function testDotNotationNotOverride(): void
    {
        $table = $this->getTableLocator()->get('Comments');
        $articles = $table->belongsTo('Articles');
        $specialTags = $articles->hasMany('SpecialTags');
        $specialTags->belongsTo('Authors');
        $specialTags->belongsTo('Tags');

        $results = $table
            ->find()
            ->select(['name' => 'Authors.name', 'tag' => 'Tags.name'])
            ->matching('Articles.SpecialTags.Tags')
            ->matching('Articles.SpecialTags.Authors', function ($q) {
                return $q->where(['Authors.id' => 2]);
            })
            ->distinct()
            ->enableHydration(false)
            ->toArray();

        $this->assertEquals([['name' => 'nate', 'tag' => 'tag1']], $results);
    }

    /**
     * Test expression based ordering with unions.
     */
    public function testComplexOrderWithUnion(): void
    {
        $table = $this->getTableLocator()->get('Comments');
        $query = $table->find();
        $inner = $table->find()
            ->select(['content' => 'comment'])
            ->where(['id >' => 3]);
        $inner2 = $table->find()
            ->select(['content' => 'comment'])
            ->where(['id <' => 3]);

        $order = $query->func()->concat(['content' => 'literal', 'test']);

        $query->select(['inside.content'])
            ->from(['inside' => $inner->unionAll($inner2)])
            ->orderByAsc($order);

        $results = $query->toArray();
        $this->assertCount(5, $results);
    }

    /**
     * Test that associations that are loaded with subqueries
     * do not cause errors when the subquery has a limit & order clause.
     */
    public function testEagerLoadOrderAndSubquery(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $table->hasMany('Comments', [
            'strategy' => 'subquery',
        ]);
        $query = $table->find()
            ->select(['score' => 100])
            ->enableAutoFields()
            ->contain(['Comments'])
            ->limit(5)
            ->orderBy(['score' => 'desc']);
        $result = $query->all();
        $this->assertCount(3, $result);
    }

    /**
     * Tests that having bound placeholders in the order clause does not result
     * in an error when trying to count a query.
     */
    public function testCountWithComplexOrderBy(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $query = $table->find();
        $query->orderByDesc(
            $query->expr()->case()->when(['id' => 3])->then(1)->else(0),
        );
        $query->orderBy(['title' => 'desc']);
        // Executing the normal query before getting the count
        $query->all();
        $this->assertSame(3, $query->count());

        $table = $this->getTableLocator()->get('Articles');
        $query = $table->find();
        $query->orderByDesc(
            $query->expr()->case()->when(['id' => 3])->then(1)->else(0),
        );
        $query->orderByDesc($query->expr()->add(['id' => 3]));
        // Not executing the query first, just getting the count
        $this->assertSame(3, $query->count());
    }

    /**
     * Tests that the now() function expression can be used in the
     * where clause of a query
     *
     * @see https://github.com/cakephp/cakephp/issues/7943
     */
    public function testFunctionInWhereClause(): void
    {
        $table = $this->getTableLocator()->get('Comments');
        $table->updateAll(['updated' => DateTime::now()->addDays(2)], ['id' => 6]);
        $query = $table->find();
        $result = $query->where(['updated >' => $query->func()->now('datetime')])->first();
        $this->assertSame(6, $result->id);
    }

    /**
     * Tests that `notMatching()` can be used on `belongsToMany`
     * associations without passing a query builder callback.
     */
    public function testNotMatchingForBelongsToManyWithoutQueryBuilder(): void
    {
        $Articles = $this->getTableLocator()->get('Articles');
        $Articles->belongsToMany('Tags');

        $result = $Articles->find('list')->notMatching('Tags')->toArray();
        $expected = [
            3 => 'Third Article',
        ];

        $this->assertEquals($expected, $result);
    }

    /**
     * Tests deep formatters get the right object type when applied in a beforeFind
     *
     * @see https://github.com/cakephp/cakephp/issues/9787
     */
    public function testFormatDeepDistantAssociationRecords2(): void
    {
        $table = $this->getTableLocator()->get('authors');
        $table->hasMany('articles');
        $articles = $table->getAssociation('articles')->getTarget();
        $articles->hasMany('articlesTags');
        $tags = $articles->getAssociation('articlesTags')->getTarget()->belongsTo('tags');

        $tags->getTarget()->getEventManager()->on('Model.beforeFind', function ($e, $query): void {
            $query->formatResults(function ($results) {
                return $results->map(function (Entity $tag) {
                    $tag->name .= ' - visited';

                    return $tag;
                });
            });
        });

        $query = $table->find()->contain(['articles.articlesTags.tags']);

        $query->mapReduce(function ($row, $key, $mr): void {
            foreach ((array)$row->articles as $article) {
                foreach ((array)$article->articles_tags as $articleTag) {
                    $mr->emit($articleTag->tag->name);
                }
            }
        });

        $expected = ['tag1 - visited', 'tag2 - visited', 'tag1 - visited', 'tag3 - visited'];
        $this->assertEquals($expected, $query->toArray());
    }

    /**
     * Tests that subqueries can be used with function expressions.
     */
    public function testFunctionExpressionWithSubquery(): void
    {
        $table = $this->getTableLocator()->get('Articles');

        $query = $table
            ->find()
            ->select(function (SelectQuery $q) use ($table): array {
                return [
                    'value' => $q
                        ->func()
                        ->ABS([
                            $table
                                ->getConnection()
                                ->selectQuery(-1),
                        ])
                        ->setReturnType('integer'),
                ];
            });

        $result = $query->first()->get('value');
        $this->assertSame(1, $result);
    }

    /**
     * Tests that correlated subqueries can be used with function expressions.
     */
    public function testFunctionExpressionWithCorrelatedSubquery(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $table->belongsTo('Authors');

        $query = $table
            ->find()
            ->select(function (SelectQuery $q) use ($table): array {
                return [
                    'value' => $q->func()->UPPER([
                        $table
                            ->getAssociation('Authors')
                            ->find()
                            ->select(['Authors.name'])
                            ->where(function (QueryExpression $exp) {
                                return $exp->equalFields('Authors.id', 'Articles.author_id');
                            }),
                    ]),
                ];
            });

        $result = $query->first()->get('value');
        $this->assertSame('MARIANO', $result);
    }

    /**
     * Tests that subqueries can be used with multi argument function expressions.
     */
    public function testMultiArgumentFunctionExpressionWithSubquery(): void
    {
        $table = $this->getTableLocator()->get('Articles');

        $query = $table
            ->find()
            ->select(function (SelectQuery $q) use ($table): array {
                return [
                    'value' => $q
                        ->func()
                        ->ROUND(
                            [
                                $table
                                    ->getConnection()
                                    ->selectQuery(1.23456),
                                2,
                            ],
                            [null, 'integer'],
                        )
                        ->setReturnType('float'),
                ];
            });

        $result = $query->first()->get('value');
        $this->assertSame(1.23, $result);
    }

    /**
     * Tests that correlated subqueries can be used with multi argument function expressions.
     */
    public function testMultiArgumentFunctionExpressionWithCorrelatedSubquery(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $table->belongsTo('Authors');

        $this->assertSame(
            1,
            $table->getAssociation('Authors')->updateAll(['name' => null], ['id' => 3]),
        );

        $query = $table
            ->find()
            ->select(function (SelectQuery $q) use ($table): array {
                return [
                    'value' => $q->func()->coalesce([
                        $table
                            ->getAssociation('Authors')
                            ->find()
                            ->select(['Authors.name'])
                            ->where(function (QueryExpression $exp) {
                                return $exp->equalFields('Authors.id', 'Articles.author_id');
                            }),
                        '1',
                    ]),
                ];
            });

        $results = $query->all()->extract('value')->toArray();
        $this->assertEquals(['mariano', '1', 'mariano'], $results);
    }

    /**
     * Tests that subqueries can be used with function expressions that are being transpiled.
     */
    public function testTranspiledFunctionExpressionWithSubquery(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $table->belongsTo('Authors');

        $query = $table
            ->find()
            ->select(function (SelectQuery $q) use ($table): array {
                return [
                    'value' => $q->func()->concat([
                        $table
                            ->getAssociation('Authors')
                            ->find()
                            ->select(['Authors.name'])
                            ->where(['Authors.id' => 1]),
                        ' appended',
                    ]),
                ];
            });

        $result = $query->first()->get('value');
        $this->assertSame('mariano appended', $result);
    }

    /**
     * Tests that correlated subqueries can be used with function expressions that are being transpiled.
     */
    public function testTranspiledFunctionExpressionWithCorrelatedSubquery(): void
    {
        $table = $this->getTableLocator()->get('Articles');
        $table->belongsTo('Authors');

        $query = $table
            ->find()
            ->select(function (SelectQuery $q) use ($table): array {
                return [
                    'value' => $q->func()->concat([
                        $table
                            ->getAssociation('Authors')
                            ->find()
                            ->select(['Authors.name'])
                            ->where(function (QueryExpression $exp) {
                                return $exp->equalFields('Authors.id', 'Articles.author_id');
                            }),
                        ' appended',
                    ]),
                ];
            });

        $result = $query->first()->get('value');
        $this->assertSame('mariano appended', $result);
    }

    /**
     * Test that eager loading with subquery strategy properly preserves limit and order clauses.
     * This is a regression test for issue #11395 where limit and order clauses were not
     * properly propagated in eager loaded associations.
     *
     * @see https://github.com/cakephp/cakephp/issues/11395
     */
    public function testEagerLoadingWithOrderAndLimitPreservation(): void
    {
        // Set up Authors table with Articles association
        $authors = $this->getTableLocator()->get('Authors');
        $articles = $this->getTableLocator()->get('Articles');
        $authors->hasMany('Articles', [
            'foreignKey' => 'author_id',
            'strategy' => 'subquery',
        ]);

        // First, ensure we have an author with more than 2 articles to properly test the limit
        // Create additional test articles for author_id 1 (mariano)
        $testArticles = [
            ['author_id' => 1, 'title' => 'Test Article X', 'body' => 'Body X', 'published' => 'Y'],
            ['author_id' => 1, 'title' => 'Test Article Y', 'body' => 'Body Y', 'published' => 'Y'],
            ['author_id' => 1, 'title' => 'Test Article Z', 'body' => 'Body Z', 'published' => 'Y'],
        ];

        foreach ($testArticles as $article) {
            $entity = $articles->newEntity($article);
            $articles->save($entity);
        }

        // Verify author 1 now has more than 2 articles
        $totalArticles = $articles->find()
            ->where(['author_id' => 1])
            ->count();
        $this->assertGreaterThan(2, $totalArticles, 'Test requires author to have more than 2 articles');

        // Test with both order and limit - both should be preserved
        $query = $authors->find()
            ->contain(['Articles' => function ($q) {
                return $q->orderBy(['Articles.id' => 'DESC'])
                    ->limit(2);
            }])
            ->where(['Authors.id' => 1]);

        $result = $query->first();
        $this->assertInstanceOf(EntityInterface::class, $result);
        $this->assertNotEmpty($result->articles, 'Author should have articles');

        // Check that we got exactly 2 articles due to the limit (not less)
        $this->assertCount(2, $result->articles, 'Should return exactly 2 articles when limit is applied');

        // Verify that articles are ordered by id DESC
        $ids = collection($result->articles)->extract('id')->toArray();
        $sortedIds = $ids;
        rsort($sortedIds);
        $this->assertEquals($sortedIds, $ids, 'Articles should be ordered by id DESC');

        // Verify we got the 2 articles with highest IDs
        $allIds = $articles->find()
            ->select(['id'])
            ->where(['author_id' => 1])
            ->orderBy(['id' => 'DESC'])
            ->limit(2)
            ->all()
            ->extract('id')
            ->toArray();
        $this->assertEquals($allIds, $ids, 'Should return the 2 articles with highest IDs');

        // Test with only order (no limit) - order should be preserved
        $query = $authors->find()
            ->contain(['Articles' => function ($q) {
                return $q->orderBy(['Articles.title' => 'ASC']);
            }])
            ->where(['Authors.id' => 1]);

        $result = $query->first();
        $this->assertInstanceOf(EntityInterface::class, $result);
        $this->assertGreaterThan(2, count($result->articles), 'Should have all articles when no limit');

        $titles = collection($result->articles)->extract('title')->toArray();
        $sortedTitles = $titles;
        sort($sortedTitles);
        $this->assertEquals($sortedTitles, $titles, 'Articles should be ordered by title ASC');

        // Test with only limit (no order) - limit should be respected
        $query = $authors->find()
            ->contain(['Articles' => function ($q) {
                return $q->limit(1);
            }])
            ->where(['Authors.id' => 1]);

        $result = $query->first();
        $this->assertInstanceOf(EntityInterface::class, $result);
        $this->assertCount(1, $result->articles, 'Should return exactly 1 article when limit is 1');
    }

    /**
     * Test that executed queries, can still be used as subqueries
     */
    public function testExecutedSubqueryCanBeReused(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $users = $this->getTableLocator()->get('Users');
        $articles->belongsTo('Users', [
            'foreignKey' => 'author_id',
        ]);

        $subquery1 = $articles->find()
            ->select(['id'])
            ->where(['title LIKE' => '%First%', 'id >=' => 1]);

        $subquery2 = $users->find()
            ->select(['id'])
            ->where(['username' => 'mariano']);

        // Execute the query to force it to have a different value binder
        $subquery1->all();

        $query = $articles->find()
            ->contain('Users')
            ->where([
                'Users.id IN' => $subquery2,
                'Articles.id IN' => $subquery1,
            ]);
        $result = $query->all()->toArray();

        // If these assertions fail, the query is likely malformed
        $this->assertCount(1, $result);
        $this->assertEquals('First Article', $result[0]->title);
        $this->assertNotEmpty($result[0]->user);
    }

    /**
     * The subquery strategy must not strip the ORDER BY from the query it is given.
     *
     * The loader for the first association would otherwise leave the caller's query without an
     * ORDER BY, so every subsequent loader builds its filtering subquery unordered, pages on the
     * wrong rows and returns no results at all.
     */
    public function testSubqueryStrategyDoesNotMutateOrder(): void
    {
        $authors = $this->getTableLocator()->get('Authors');
        $authors->hasMany('Articles', ['strategy' => Association::STRATEGY_SUBQUERY]);

        $query = $authors->find()
            ->contain(['Articles'])
            ->orderBy(['Authors.id' => 'DESC'])
            ->limit(2);

        $this->assertCount(1, $query->clause('order'));
        $query->all()->toArray();
        $this->assertCount(1, $query->clause('order'), 'The ORDER BY was removed from the query.');
    }

    /**
     * Every hasMany in the contain list must be loaded, not just the first one.
     *
     * Ordering by id DESC with a limit of 2 pages onto authors 4 and 3. An unordered subquery
     * would instead filter on authors 1 and 2, so author 4's comment goes missing.
     */
    public function testSubqueryStrategyWithMultipleHasMany(): void
    {
        $authors = $this->getTableLocator()->get('Authors');
        $authors->hasMany('Articles', ['strategy' => Association::STRATEGY_SUBQUERY]);
        $authors->hasMany('Comments', [
            'foreignKey' => 'user_id',
            'strategy' => Association::STRATEGY_SUBQUERY,
        ]);

        $results = $this->getTableLocator()->get('Authors')->find()
            ->contain(['Articles', 'Comments'])
            ->orderBy(['Authors.id' => 'DESC'])
            ->limit(2)
            ->all()
            ->toArray();

        $this->assertCount(2, $results);
        $this->assertSame([4, 3], array_map(fn(EntityInterface $author) => $author->id, $results));

        // Second hasMany in the contain list: empty before the fix.
        $this->assertCount(1, $results[0]->comments);
        $this->assertSame(4, $results[0]->comments[0]->user_id);
        $this->assertEmpty($results[0]->articles);

        // First hasMany in the contain list: loaded correctly either way.
        $this->assertCount(1, $results[1]->articles);
        $this->assertSame('Second Article', $results[1]->articles[0]->title);
        $this->assertEmpty($results[1]->comments);
    }

    /**
     * Ordering on a column other than the binding key must not produce an invalid subquery.
     *
     * The filtering subquery reduces its SELECT to the binding key and groups by it. Sorting it by
     * a column that takes part in neither is rejected by Postgres with a grouping error, so the
     * ordered columns have to join the GROUP BY.
     */
    public function testSubqueryStrategyOrderedByNonKeyColumn(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsTo('Authors');
        $articles->hasMany('Comments', ['strategy' => Association::STRATEGY_SUBQUERY]);

        $results = $articles->find()
            ->contain(['Comments'])
            ->innerJoinWith('Authors')
            ->orderBy(['Authors.name' => 'ASC', 'Articles.id' => 'ASC'])
            ->limit(2)
            ->all()
            ->toArray();

        $this->assertSame([2, 1], array_map(fn(EntityInterface $article) => $article->id, $results));

        // Only reachable when the subquery kept the same ordered window as the parent query.
        $this->assertCount(2, $results[0]->comments);
        $this->assertCount(4, $results[1]->comments);
    }

    /**
     * orderByAsc()/orderByDesc() store the column inside an OrderClauseExpression under a numeric
     * key instead of using the column as the key, and have to reach the GROUP BY just the same.
     */
    public function testSubqueryStrategyOrderedByExpression(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsTo('Authors');
        $articles->hasMany('Comments', ['strategy' => Association::STRATEGY_SUBQUERY]);

        $results = $articles->find()
            ->contain(['Comments'])
            ->innerJoinWith('Authors')
            ->orderByAsc('Authors.name')
            ->orderByAsc('Articles.id')
            ->limit(2)
            ->all()
            ->toArray();

        $this->assertSame([2, 1], array_map(fn(EntityInterface $article) => $article->id, $results));
        $this->assertCount(2, $results[0]->comments);
        $this->assertCount(4, $results[1]->comments);
    }

    /**
     * MariaDB filtering subqueries should use DISTINCT for deduplication.
     *
     * A GROUP BY combined with ORDER BY, LIMIT, and OFFSET triggers MariaDB's lateral-derived
     * optimization, which can apply the page window per joined row and return incorrect associations.
     * Other drivers retain the existing GROUP BY behavior. Smaller limits don't use a subquery.
     */
    public function testSubqueryStrategyDeduplicatesPaginatedResults(): void
    {
        $logger = new ArrayLog();
        $articles = $this->getTableLocator()->get('Articles');
        $driver = $articles->getConnection()->getDriver();
        $previousLogger = $driver->getLogger();
        $driver->setLogger($logger);

        try {
            $articles->belongsTo('Authors');
            $articles->hasMany('Comments', ['strategy' => Association::STRATEGY_SUBQUERY]);

            $results = $articles->find()
                ->contain(['Comments'])
                ->innerJoinWith('Authors')
                ->orderBy(['Authors.name' => 'ASC', 'Articles.id' => 'ASC'])
                ->limit(1001)
                ->offset(1)
                ->all()
                ->toArray();
        } finally {
            if ($previousLogger) {
                $driver->setLogger($previousLogger);
            } else {
                $driver->disableQueryLogging();
            }
        }

        $this->assertCount(2, $results);
        $this->assertSame(1, $results[0]->id);
        $this->assertCount(4, $results[0]->comments);

        $subqueries = array_filter(
            $logger->read(),
            fn(string $message): bool => str_contains($message, 'INNER JOIN (SELECT'),
        );
        $this->assertCount(1, $subqueries, implode("\n", $logger->read()));

        $sql = array_pop($subqueries);
        if ($driver instanceof Mysql && $driver->isMariadb()) {
            $this->assertStringContainsString('INNER JOIN (SELECT DISTINCT', $sql);
            $this->assertStringNotContainsString('GROUP BY', $sql);
            $this->assertMatchesRegularExpression('/SELECT DISTINCT .+name.+ FROM/', $sql);

            return;
        }

        $this->assertStringNotContainsString('SELECT DISTINCT', $sql);
        $this->assertMatchesRegularExpression('/GROUP BY .+name/', $sql);
    }

    /**
     * A random order never returns the same rows twice, so a filtering subquery
     * can't find the rows of the query again.
     */
    public function testSubqueryStrategyLimitWithRandomOrder(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->hasMany('Comments');
        $articles->belongsToMany('Tags');

        for ($i = 0; $i < 20; $i++) {
            $query = $articles->find();
            $article = $query
                ->contain(['Comments', 'Tags'])
                ->where(['Articles.id <' => 3])
                ->orderBy([$query->func()->rand()])
                ->limit(1)
                ->firstOrFail();

            $this->assertCount($article->id === 1 ? 4 : 2, $article->comments);
            $this->assertCount(2, $article->tags);
        }
    }

    /**
     * Without the binding key the association stays empty, as with a filtering subquery.
     */
    public function testSubqueryStrategyLimitWithoutBindingKey(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->hasMany('Comments');
        $articles->belongsToMany('Tags');

        $article = $articles->find()
            ->select('title')
            ->contain(['Comments', 'Tags'])
            ->orderBy(['Articles.id' => 'ASC'])
            ->firstOrFail();

        $this->assertSame('First Article', $article->title);
        $this->assertSame([], $article->comments);
        $this->assertSame([], $article->tags);
    }

    /**
     * The strategy of a limited query must not be used for the next execution of the query.
     */
    public function testSubqueryStrategyLimitIsNotKept(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->hasMany('Comments');

        $query = $articles->find()->contain(['Comments'])->orderBy(['Articles.id' => 'ASC']);
        $this->assertCount(4, $query->limit(1)->all()->first()->comments);

        $strategies = [];
        $articles->Comments->getEventManager()->on(
            'Model.beforeFind',
            function ($event, SelectQuery $query) use (&$strategies): void {
                $strategies[] = $query->clause('join') ? 'subquery' : 'select';
            },
        );
        $this->assertCount(4, $query->limit(1001)->all()->first()->comments);
        $this->assertCount(4, $query->limit(1)->all()->first()->comments);
        $this->assertSame(['subquery', 'select'], $strategies);
    }

    /**
     * Databases limit the parameters of a query, and SQLite the depth of the conditions for composite keys.
     */
    public function testSubqueryStrategySwitchedWithManyCompositeKeys(): void
    {
        $authors = $this->getTableLocator()->get('SiteAuthors');
        $authors->hasMany('SiteArticles', ['foreignKey' => ['author_id', 'site_id'], 'sort' => 'SiteArticles.id']);
        foreach (array_chunk(range(5, 1204), 400) as $ids) {
            $insertAuthors = $authors->insertQuery()->insert(['id', 'site_id', 'name']);
            $insertArticles = $authors->SiteArticles->insertQuery()->insert(['id', 'site_id', 'author_id']);
            foreach ($ids as $id) {
                $insertAuthors->values(['id' => $id, 'site_id' => 1, 'name' => 'Author']);
                $insertArticles->values(['id' => $id, 'site_id' => 1, 'author_id' => $id]);
            }
            $insertAuthors->execute();
            $insertArticles->execute();
        }

        $results = $authors->find()
            ->contain(['SiteArticles'])
            ->where(['SiteAuthors.id >=' => 5])
            ->epilog('/* comment */')
            ->all();

        $expected = [];
        $actual = [];
        foreach ($results as $author) {
            $expected[$author->id] = [$author->id];
            $actual[$author->id] = array_column($author->site_articles, 'id');
        }
        $this->assertCount(1200, $actual);
        $this->assertSame($expected, $actual);
    }

    /**
     * Only the first query of a union was reduced to the binding key.
     */
    public function testSubqueryStrategyWithUnion(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->hasMany('Comments');
        $articles->belongsToMany('Tags');

        $results = $articles->find()
            ->contain(['Comments', 'Tags'])
            ->where(['Articles.id' => 1])
            ->unionAll($articles->find()->where(['Articles.id' => 2]))
            ->all()
            ->indexBy('id')
            ->toArray();

        $this->assertCount(2, $results);
        $this->assertCount(4, $results[1]->comments);
        $this->assertCount(2, $results[1]->tags);
        $this->assertCount(2, $results[2]->comments);
        $this->assertCount(2, $results[2]->tags);
    }

    /**
     * Postgres does not allow a locking clause in the grouped filtering subquery.
     */
    public function testSubqueryStrategyWithLock(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $this->skipIf(!$articles->getConnection()->getDriver() instanceof Postgres, 'Uses a Postgres locking clause.');
        $articles->hasMany('Comments');

        $article = $articles->find()
            ->contain(['Comments'])
            ->where(['Articles.id' => 2])
            ->epilog('FOR UPDATE')
            ->all()
            ->first();

        $this->assertCount(2, $article->comments);
    }

    /**
     * The ORDER BY decides which rows a DISTINCT ON returns.
     */
    public function testSubqueryStrategyWithDistinctOn(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $this->skipIf(!$articles->getConnection()->getDriver() instanceof Postgres, 'Uses DISTINCT ON.');
        $articles->hasMany('Comments');

        foreach (['ASC' => 4, 'DESC' => 2] as $direction => $comments) {
            $article = $articles->find()
                ->contain(['Comments'])
                ->where(['Articles.id <' => 3])
                ->distinct(['Articles.published'])
                ->orderBy(['Articles.published' => 'ASC', 'Articles.id' => $direction])
                ->all()
                ->first();

            $this->assertCount($comments, $article->comments);
        }
    }

    /**
     * Test for https://github.com/cakephp/cakephp/issues/19608
     *
     * The conditions of a nested innerJoinWith() belong to that association's join only.
     * Databases that do not resolve the ON clause strictly, such as SQLite, accept the
     * misplaced reference, so the condition has to be counted in the generated SQL.
     */
    public function testNestedMatchingConditionsStayOnTheirOwnJoin(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->hasMany('Comments');
        $articles->Comments->getTarget()->belongsTo('Profiles', ['foreignKey' => 'user_id']);
        $articles->belongsToMany('Tags', ['strategy' => Association::STRATEGY_SUBQUERY]);

        $driver = $articles->getConnection()->getDriver();
        $previousLogger = $driver->getLogger();
        $logger = new ArrayLog();
        $driver->setLogger($logger);

        try {
            $articles->find()
                ->contain(['Tags'])
                ->innerJoinWith('Comments', fn(SelectQuery $q): SelectQuery => $q->innerJoinWith(
                    'Profiles',
                    fn(SelectQuery $q): SelectQuery => $q->where(['Profiles.last_name' => 'iglesias']),
                ))
                ->all()
                ->toArray();
        } finally {
            if ($previousLogger) {
                $driver->setLogger($previousLogger);
            } else {
                $driver->disableQueryLogging();
            }
        }

        $logs = $logger->read();
        if ($driver instanceof Mysql && $driver->isMariadb()) {
            // Mariadb requires a specific query optimization that replaces GROUP BY with DISTINCT
            $distinct = array_filter(
                $logs,
                fn(string $message): bool => str_contains($message, 'SELECT DISTINCT'),
            );
            $this->assertCount(1, $distinct, implode("\n", $logs));
            $sql = array_pop($distinct);
            $this->assertSame(1, substr_count($sql, 'last_name'), $sql);

            return;
        }

        // The filtering subquery built for Tags is the only grouped statement the query above runs.
        $grouped = array_filter(
            $logs,
            fn(string $message): bool => str_contains($message, 'GROUP BY'),
        );
        $this->assertCount(1, $grouped, implode("\n", $logs));

        $sql = array_pop($grouped);
        $this->assertSame(1, substr_count($sql, 'last_name'), $sql);
    }

    /**
     * Test for https://github.com/cakephp/cakephp/issues/19609
     *
     * The subquery filter groups by the source binding key and inherits the query's LIMIT,
     * so for an association that hangs off another association it describes a different set
     * of keys than the rows the query returned.
     */
    public function testLimitedQueryLoadsNestedAssociationOfJoinedTable(): void
    {
        $comments = $this->getTableLocator()->get('Comments');
        $comments->belongsTo('Articles');
        $comments->Articles->getTarget()
            ->belongsToMany('Tags', ['strategy' => Association::STRATEGY_SUBQUERY]);

        $comment = $comments->find()
            ->contain(['Articles' => ['Tags']])
            ->orderBy(['Articles.id' => 'ASC'])
            ->limit(1)
            ->offset(1)
            ->all()
            ->first();

        $this->assertSame(1, $comment->article->id);
        $this->assertCount(2, $comment->article->tags);
    }
}
