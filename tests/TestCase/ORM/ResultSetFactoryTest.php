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
 * @since         5.0.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\ORM;

use Cake\Collection\CollectionInterface;
use Cake\Core\Exception\CakeException;
use Cake\Database\Log\QueryLogger;
use Cake\Database\StatementInterface;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\ResultSetInterface;
use Cake\Log\Log;
use Cake\ORM\DtoMapper;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\ResultSetFactory;
use Cake\ORM\Table;
use Cake\TestSuite\TestCase;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use TestApp\Dto\ArticleArrayDto;
use TestApp\Dto\ArticleDto;
use TestApp\Dto\AuthorArrayDto;
use TestApp\Dto\AuthorDto;
use TestApp\Dto\CommentDto;
use TestApp\Dto\SimpleArticleDto;

/**
 * ResultSetFactory test case.
 */
class ResultSetFactoryTest extends TestCase
{
    /**
     * @var array<string>
     */
    protected array $fixtures = ['core.Articles', 'core.Authors', 'core.Comments'];

    /**
     * @var \Cake\ORM\Table
     */
    protected $table;

    /**
     * @var array
     */
    protected $fixtureData;

    /**
     * @var \Cake\Datasource\ConnectionInterface
     */
    protected $connection;

    /**
     * @var \Cake\ORM\ResultSetFactory
     */
    protected $factory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = ConnectionManager::get('test');
        $this->table = new Table([
            'table' => 'articles',
            'connection' => $this->connection,
        ]);
        $this->factory = new ResultSetFactory();

        $this->fixtureData = [
            ['id' => 1, 'author_id' => 1, 'title' => 'First Article', 'body' => 'First Article Body', 'published' => 'Y'],
            ['id' => 2, 'author_id' => 3, 'title' => 'Second Article', 'body' => 'Second Article Body', 'published' => 'Y'],
            ['id' => 3, 'author_id' => 1, 'title' => 'Third Article', 'body' => 'Third Article Body', 'published' => 'Y'],
        ];
    }

    public function testSetResultSetClass(): void
    {
        $mock = Mockery::mock(ResultSetInterface::class);

        $this->factory->setResultSetClass($mock::class);
        $this->assertSame($mock::class, $this->factory->getResultSetClass());
    }

    public function testDebugInfo(): void
    {
        $query = $this->table->find('all');
        $results = $query->all();
        $expected = [
            'count' => 3,
            'items' => $results->toArray(),
        ];
        $this->assertSame($expected, $results->__debugInfo());
    }

    /**
     * Test that eagerLoader leaves empty associations unpopulated.
     */
    public function testBelongsToEagerLoaderLeavesEmptyAssociation(): void
    {
        $comments = $this->getTableLocator()->get('Comments');
        $comments->belongsTo('Articles');

        // Clear the articles table so we can trigger an empty belongsTo
        $this->table->deleteAll([]);

        $comment = $comments->find()->where(['Comments.id' => 1])
            ->contain(['Articles'])
            ->enableHydration(false)
            ->first();
        $this->assertSame(1, $comment['id']);
        $this->assertNotEmpty($comment['comment']);
        $this->assertNull($comment['article']);

        $comment = $comments->get(1, ...['contain' => ['Articles']]);
        $this->assertNull($comment->article);
        $this->assertSame(1, $comment->id);
        $this->assertNotEmpty($comment->comment);
    }

    /**
     * Test showing associated record is preserved when selecting only field with
     * null value if auto fields is disabled.
     */
    public function testBelongsToEagerLoaderWithAutoFieldsFalse(): void
    {
        $authors = $this->getTableLocator()->get('Authors');

        $author = $authors->newEntity(['name' => null]);
        $authors->save($author);

        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsTo('Authors');

        $article = $articles->newEntity([
            'author_id' => $author->id,
            'title' => 'article with author with null name',
        ]);
        $articles->save($article);

        $result = $articles->find()
            ->select(['Articles.id', 'Articles.title', 'Authors.name'])
            ->contain(['Authors'])
            ->where(['Articles.id' => $article->id])
            ->disableAutoFields()
            ->enableHydration(false)
            ->first();

        $this->assertNotNull($result['author']);
    }

    /**
     * Test that eagerLoader leaves empty associations unpopulated.
     */
    public function testHasOneEagerLoaderLeavesEmptyAssociation(): void
    {
        $this->table->hasOne('Comments');

        // Clear the comments table so we can trigger an empty hasOne.
        $comments = $this->getTableLocator()->get('Comments');
        $comments->deleteAll([]);

        $article = $this->table->get(1, ...['contain' => ['Comments']]);
        $this->assertNull($article->comment);
        $this->assertSame(1, $article->id);
        $this->assertNotEmpty($article->title);

        $article = $this->table->find()->where(['articles.id' => 1])
            ->contain(['Comments'])
            ->enableHydration(false)
            ->first();
        $this->assertNull($article['comment']);
        $this->assertSame(1, $article['id']);
        $this->assertNotEmpty($article['title']);
    }

    /**
     * Test that fetching rows does not fail when no fields were selected
     * on the default alias.
     */
    public function testFetchMissingDefaultAlias(): void
    {
        $comments = $this->getTableLocator()->get('Comments');
        $query = $comments->find()->select(['Other__field' => 'test']);
        $query->disableAutoFields();

        $row = ['Other__field' => 'test'];
        $statement = Mockery::mock(StatementInterface::class);
        $statement->shouldReceive('fetchAll')
            ->andReturn([$row]);

        $results = $this->factory->createResultSet($statement->fetchAll(), $query);
        $this->assertNotEmpty($results);
    }

    /**
     * The commenter and the article's author both come from Authors.
     * The commenter should stay in _matchingData while the author is nested under the article.
     */
    public function testMatchingWithNestedContain(): void
    {
        $comments = $this->getTableLocator()->get('Comments');
        $comments->belongsTo('Commenters', ['className' => 'Authors', 'foreignKey' => 'user_id']);
        $comments->belongsTo('Articles')->getTarget()->belongsTo('Authors');

        $result = $comments->find()
            ->matching('Commenters')
            ->contain('Articles.Authors')
            ->where(['Comments.id' => 1])
            ->firstOrFail();

        $this->assertSame('nate', $result->_matchingData['Commenters']->name);
        $this->assertSame('mariano', $result->article->author->name);
    }

    /**
     * Test that associations have source() correctly set.
     */
    public function testSourceOnContainAssociations(): void
    {
        $this->loadPlugins(['TestPlugin']);
        $comments = $this->getTableLocator()->get('TestPlugin.Comments');
        $comments->belongsTo('Authors', [
            'className' => 'TestPlugin.Authors',
            'foreignKey' => 'user_id',
        ]);
        $result = $comments->find()->contain(['Authors'])->first();
        $this->assertSame('TestPlugin.Comments', $result->getSource());
        $this->assertSame('TestPlugin.Authors', $result->author->getSource());

        $result = $comments->find()
            ->matching('Authors', fn($q) => $q->where(['Authors.id' => 1]))
            ->first();
        $this->assertSame('TestPlugin.Comments', $result->getSource());
        $this->assertSame('TestPlugin.Authors', $result->_matchingData['Authors']->getSource());
        $this->clearPlugins();
    }

    /**
     * @see https://github.com/cakephp/cakephp/issues/14676
     */
    public function testQueryLoggingForSelectsWithZeroRows(): void
    {
        Log::setConfig('queries', ['className' => 'Array']);

        $logger = new QueryLogger();
        $this->connection->getDriver()->setLogger($logger);

        $messages = Log::engine('queries')->read();
        $this->assertCount(0, $messages);

        $results = $this->table->find('all')
            ->where(['id' => 0])
            ->all();

        $this->assertCount(0, $results);

        $messages = Log::engine('queries')->read();
        $message = array_pop($messages);
        $this->assertStringContainsString('SELECT', $message);

        Log::reset();
    }

    /**
     * Test projectAs() returns DTOs instead of entities.
     */
    public function testProjectAsSimpleDto(): void
    {
        DtoMapper::clearCache();

        $result = $this->table->find()
            ->where(['id' => 1])
            ->projectAs(SimpleArticleDto::class)
            ->first();

        $this->assertInstanceOf(SimpleArticleDto::class, $result);
        $this->assertSame(1, $result->id);
        $this->assertSame('First Article', $result->title);
        $this->assertSame('First Article Body', $result->body);
    }

    /**
     * Test Table::projectAs() returns a concrete list of DTOs from a default query.
     */
    public function testTableProjectAs(): void
    {
        DtoMapper::clearCache();

        $results = $this->table->projectAs(SimpleArticleDto::class);

        $this->assertInstanceOf(ResultSetInterface::class, $results);
        $this->assertCount(3, $results);
        $this->assertContainsOnlyInstancesOf(SimpleArticleDto::class, $results->toArray());
        $this->assertSame(1, $results->first()->id);
        $this->assertSame([1, 2, 3], $results->map(fn(SimpleArticleDto $dto): int => $dto->id)->toList());
    }

    /**
     * Test Table::projectAs() with a pre-built query.
     */
    public function testTableProjectAsWithQuery(): void
    {
        DtoMapper::clearCache();

        $query = $this->table->find()->where(['id' => 1]);
        $results = $this->table->projectAs(SimpleArticleDto::class, $query);

        $this->assertCount(1, $results);
        $this->assertInstanceOf(SimpleArticleDto::class, $results->first());
        $this->assertSame('First Article', $results->first()->title);
    }

    /**
     * Test Table::projectAs() leaves the passed query untouched, so it still returns entities.
     */
    public function testTableProjectAsDoesNotModifyQuery(): void
    {
        DtoMapper::clearCache();

        $query = $this->table->find()->where(['id' => 1]);
        $this->table->projectAs(SimpleArticleDto::class, $query);

        $this->assertTrue($query->isHydrationEnabled());
        $this->assertInstanceOf(EntityInterface::class, $query->first());
    }

    /**
     * Test Table::projectAs() accepts a query that already projects through the deprecated query method.
     */
    public function testTableProjectAsWithQueryLevelProjection(): void
    {
        DtoMapper::clearCache();

        $query = $this->table->find()->where(['id' => 1])->projectAs(SimpleArticleDto::class);

        $this->assertInstanceOf(
            SimpleArticleDto::class,
            $this->table->projectAs(SimpleArticleDto::class, $query)->first(),
        );
        $this->assertInstanceOf(SimpleArticleDto::class, $this->table->projectOne(SimpleArticleDto::class, $query));
    }

    /**
     * Test Table::projectAs() maps contained associations into nested DTOs.
     *
     * @param class-string $class
     * @param class-string $authorClass
     */
    #[DataProvider('articleDtoProvider')]
    public function testTableProjectAsWithBelongsTo(string $class, string $authorClass): void
    {
        DtoMapper::clearCache();

        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsTo('Authors');

        $result = $articles->projectOne(
            $class,
            $articles->find()->contain(['Authors'])->where(['Articles.id' => 1]),
        );

        $this->assertInstanceOf($class, $result);
        $this->assertSame('First Article', $result->title);
        $this->assertInstanceOf($authorClass, $result->author);
        $this->assertSame('mariano', $result->author->name);
    }

    /**
     * @return array<string, array{class-string, class-string}>
     */
    public static function articleDtoProvider(): array
    {
        return [
            'constructor' => [ArticleDto::class, AuthorDto::class],
            'createFromArray' => [ArticleArrayDto::class, AuthorArrayDto::class],
        ];
    }

    /**
     * Test Table::projectAs() maps a HasMany association into nested DTOs.
     */
    public function testTableProjectAsWithHasMany(): void
    {
        DtoMapper::clearCache();

        $articles = $this->getTableLocator()->get('Articles');
        $articles->hasMany('Comments');

        $results = $articles->projectAs(
            ArticleDto::class,
            $articles->find()->contain(['Comments'])->orderBy(['Articles.id' => 'ASC']),
        )->toList();

        $this->assertCount(3, $results);
        $this->assertNotEmpty($results[0]->comments);
        $this->assertContainsOnlyInstancesOf(CommentDto::class, $results[0]->comments);
        $this->assertSame([], $results[2]->comments);
    }

    /**
     * Test Table::projectAs() runs after result formatters of contained associations.
     */
    public function testTableProjectAsWithAssociationFormatter(): void
    {
        DtoMapper::clearCache();

        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsTo('Authors');

        $query = $articles->find()
            ->contain([
                'Authors'
                    => fn(
                        SelectQuery $q,
                    ): SelectQuery => $q->formatResults(fn(
                        CollectionInterface $authors,
                    ): CollectionInterface => $authors->map(function (array $author): array {
                        $author['name'] = strtoupper($author['name']);

                        return $author;
                    })),
            ])
            ->where(['Articles.id' => 1]);

        $result = $articles->projectOne(ArticleDto::class, $query);

        $this->assertInstanceOf(ArticleDto::class, $result);
        $this->assertSame('MARIANO', $result->author->name);
    }

    /**
     * Test Table::projectAs() throws instead of dropping rows that are not of the requested class.
     */
    public function testTableProjectAsMismatchedRowThrows(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('is `stdClass`, expected an instance of');

        $this->table->projectAs($this->mismatchedDtoClass());
    }

    /**
     * Test Table::projectOne() returns a single DTO.
     */
    public function testTableProjectOne(): void
    {
        DtoMapper::clearCache();

        $result = $this->table->projectOne(
            SimpleArticleDto::class,
            $this->table->find()->where(['id' => 2]),
        );

        $this->assertInstanceOf(SimpleArticleDto::class, $result);
        $this->assertSame(2, $result->id);
        $this->assertSame('Second Article', $result->title);
    }

    /**
     * Test Table::projectOne() returns null when there is no row.
     */
    public function testTableProjectOneNoResult(): void
    {
        $result = $this->table->projectOne(
            SimpleArticleDto::class,
            $this->table->find()->where(['id' => 999]),
        );

        $this->assertNull($result);
    }

    /**
     * Test Table::projectOne() throws when the row is not of the requested class.
     */
    public function testTableProjectOneMismatchedRowThrows(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('is `stdClass`, expected an instance of');

        $this->table->projectOne($this->mismatchedDtoClass());
    }

    /**
     * @return class-string
     */
    protected function mismatchedDtoClass(): string
    {
        $dto = new class () {
            public static function createFromArray(array $data, bool $nested): stdClass
            {
                return new stdClass();
            }
        };

        return $dto::class;
    }

    /**
     * Test projectAs() with multiple results.
     */
    public function testProjectAsMultipleResults(): void
    {
        DtoMapper::clearCache();

        $results = $this->table->find()
            ->projectAs(SimpleArticleDto::class)
            ->toArray();

        $this->assertCount(3, $results);
        $this->assertContainsOnlyInstancesOf(SimpleArticleDto::class, $results);
    }

    /**
     * Test projectAs() with BelongsTo association.
     */
    public function testProjectAsWithBelongsTo(): void
    {
        DtoMapper::clearCache();

        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsTo('Authors');

        $result = $articles->find()
            ->contain(['Authors'])
            ->where(['Articles.id' => 1])
            ->projectAs(ArticleDto::class)
            ->first();

        $this->assertInstanceOf(ArticleDto::class, $result);
        $this->assertSame(1, $result->id);
        $this->assertSame('First Article', $result->title);
        $this->assertInstanceOf(AuthorDto::class, $result->author);
        $this->assertSame('mariano', $result->author->name);
    }

    /**
     * Test projectAs() with HasMany association.
     */
    public function testProjectAsWithHasMany(): void
    {
        DtoMapper::clearCache();

        $articles = $this->getTableLocator()->get('Articles');
        $articles->hasMany('Comments');

        $result = $articles->find()
            ->contain(['Comments'])
            ->where(['Articles.id' => 1])
            ->projectAs(ArticleDto::class)
            ->first();

        $this->assertInstanceOf(ArticleDto::class, $result);
        $this->assertSame(1, $result->id);
        $this->assertIsArray($result->comments);
        $this->assertGreaterThan(0, count($result->comments));
        $this->assertContainsOnlyInstancesOf(CommentDto::class, $result->comments);
    }

    /**
     * Test projectAs() with null BelongsTo association.
     */
    public function testProjectAsWithNullBelongsTo(): void
    {
        DtoMapper::clearCache();

        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsTo('Authors');

        // Clear authors to trigger null association
        $authors = $this->getTableLocator()->get('Authors');
        $authors->deleteAll([]);

        $result = $articles->find()
            ->contain(['Authors'])
            ->where(['Articles.id' => 1])
            ->projectAs(ArticleDto::class)
            ->first();

        $this->assertInstanceOf(ArticleDto::class, $result);
        $this->assertNull($result->author);
    }

    /**
     * Test projectAs() with empty HasMany association.
     */
    public function testProjectAsWithEmptyHasMany(): void
    {
        DtoMapper::clearCache();

        $articles = $this->getTableLocator()->get('Articles');
        $articles->hasMany('Comments');

        // Clear comments to trigger empty collection
        $comments = $this->getTableLocator()->get('Comments');
        $comments->deleteAll([]);

        $result = $articles->find()
            ->contain(['Comments'])
            ->where(['Articles.id' => 1])
            ->projectAs(ArticleDto::class)
            ->first();

        $this->assertInstanceOf(ArticleDto::class, $result);
        $this->assertSame([], $result->comments);
    }

    /**
     * Test getDtoClass() returns the DTO class.
     */
    public function testGetDtoClass(): void
    {
        $query = $this->table->find();
        $this->assertNull($query->getDtoClass());

        $query->projectAs(SimpleArticleDto::class);
        $this->assertSame(SimpleArticleDto::class, $query->getDtoClass());
    }

    /**
     * Test isDtoProjectionEnabled().
     */
    public function testIsDtoProjectionEnabled(): void
    {
        $query = $this->table->find();
        $this->assertFalse($query->isDtoProjectionEnabled());

        $query->projectAs(SimpleArticleDto::class);
        $this->assertTrue($query->isDtoProjectionEnabled());
    }

    /**
     * Test projectAs() with createFromArray factory method.
     */
    public function testProjectAsWithCreateFromArray(): void
    {
        DtoMapper::clearCache();

        $result = $this->table->find()
            ->where(['id' => 1])
            ->projectAs(ArticleArrayDto::class)
            ->first();

        $this->assertInstanceOf(ArticleArrayDto::class, $result);
        $this->assertSame(1, $result->id);
        $this->assertSame('First Article', $result->title);
        $this->assertSame('First Article Body', $result->body);
    }

    /**
     * Test projectAs() with createFromArray and BelongsTo association.
     */
    public function testProjectAsCreateFromArrayWithBelongsTo(): void
    {
        DtoMapper::clearCache();

        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsTo('Authors');

        $result = $articles->find()
            ->contain(['Authors'])
            ->where(['Articles.id' => 1])
            ->projectAs(ArticleArrayDto::class)
            ->first();

        $this->assertInstanceOf(ArticleArrayDto::class, $result);
        $this->assertSame(1, $result->id);
        $this->assertSame('First Article', $result->title);
        $this->assertInstanceOf(AuthorArrayDto::class, $result->author);
        $this->assertSame('mariano', $result->author->name);
    }

    /**
     * Test projectAs() with createFromArray and null association.
     */
    public function testProjectAsCreateFromArrayWithNullBelongsTo(): void
    {
        DtoMapper::clearCache();

        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsTo('Authors');

        // Clear authors to trigger null association
        $authors = $this->getTableLocator()->get('Authors');
        $authors->deleteAll([]);

        $result = $articles->find()
            ->contain(['Authors'])
            ->where(['Articles.id' => 1])
            ->projectAs(ArticleArrayDto::class)
            ->first();

        $this->assertInstanceOf(ArticleArrayDto::class, $result);
        $this->assertNull($result->author);
    }

    /**
     * Test getDtoHydrator() returns cached callable for plain DTOs.
     */
    public function testGetDtoHydratorPlainDto(): void
    {
        DtoMapper::clearCache();
        ResultSetFactory::clearDtoHydratorCache();

        $hydrator = $this->factory->getDtoHydrator(SimpleArticleDto::class);
        $this->assertIsCallable($hydrator);

        // Calling again should return the same cached callable
        $hydrator2 = $this->factory->getDtoHydrator(SimpleArticleDto::class);
        $this->assertSame($hydrator, $hydrator2);

        // Test the hydrator works
        $result = $hydrator(['id' => 1, 'title' => 'Test', 'body' => 'Body']);
        $this->assertInstanceOf(SimpleArticleDto::class, $result);
        $this->assertSame(1, $result->id);
        $this->assertSame('Test', $result->title);
    }

    /**
     * Test getDtoHydrator() returns cached callable for DTOs with createFromArray.
     */
    public function testGetDtoHydratorCreateFromArray(): void
    {
        DtoMapper::clearCache();
        ResultSetFactory::clearDtoHydratorCache();

        $hydrator = $this->factory->getDtoHydrator(ArticleArrayDto::class);
        $this->assertIsCallable($hydrator);

        // Calling again should return the same cached callable
        $hydrator2 = $this->factory->getDtoHydrator(ArticleArrayDto::class);
        $this->assertSame($hydrator, $hydrator2);

        // Test the hydrator works
        $result = $hydrator(['id' => 2, 'title' => 'Test 2', 'body' => 'Body 2']);
        $this->assertInstanceOf(ArticleArrayDto::class, $result);
        $this->assertSame(2, $result->id);
        $this->assertSame('Test 2', $result->title);
    }

    /**
     * Test clearDtoHydratorCache() clears the cache.
     */
    public function testClearDtoHydratorCache(): void
    {
        DtoMapper::clearCache();
        ResultSetFactory::clearDtoHydratorCache();

        // Get a hydrator to populate the cache
        $this->factory->getDtoHydrator(SimpleArticleDto::class);

        // Clear the cache
        ResultSetFactory::clearDtoHydratorCache();

        // Get the hydrator again - should be a new callable
        $hydrator2 = $this->factory->getDtoHydrator(SimpleArticleDto::class);

        // The callables should be equivalent but not the same instance
        // since the cache was cleared
        $this->assertIsCallable($hydrator2);
    }

    /**
     * Test hydrateDto() method.
     */
    public function testHydrateDto(): void
    {
        DtoMapper::clearCache();
        ResultSetFactory::clearDtoHydratorCache();

        $row = ['id' => 3, 'title' => 'Hydrate Test', 'body' => 'Body'];
        $result = $this->factory->hydrateDto($row, SimpleArticleDto::class);

        $this->assertInstanceOf(SimpleArticleDto::class, $result);
        $this->assertSame(3, $result->id);
        $this->assertSame('Hydrate Test', $result->title);
    }
}
