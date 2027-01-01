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
namespace Cake\Test\TestCase\ORM;

use Cake\Datasource\Enum\GuardMode;
use Cake\Datasource\Exception\GuardedFieldException;
use Cake\Event\EventInterface;
use Cake\I18n\DateTime;
use Cake\ORM\Association;
use Cake\ORM\Attribute\Marshal\Lowercase;
use Cake\ORM\Attribute\Marshal\Using;
use Cake\ORM\Entity;
use Cake\ORM\Marshaller;
use Cake\TestSuite\TestCase;
use Cake\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use TestApp\Model\Entity\MarshalledArticle;
use TestApp\Model\Entity\OpenArticleEntity;
use TestApp\Model\Entity\OpenTag;
use TestApp\Model\Entity\PatchableArticle;
use TestApp\Model\Entity\ProtectedArticle;
use TestApp\Model\Table\GreedyCommentsTable;
use TypeError;

use function Cake\Database\Expression\{greaterThanOrEquals, identifier};

/**
 * Marshaller test case
 */
class MarshallerTest extends TestCase
{
    protected array $fixtures = [
        'core.Articles',
        'core.Tags',
        'core.ArticlesTags',
        'core.Comments',
        'core.SpecialTags',
        'core.Users',
    ];

    /**
     * @var \Cake\ORM\Table
     */
    protected $articles;

    /**
     * @var \Cake\ORM\Table
     */
    protected $comments;

    /**
     * @var \Cake\ORM\Table
     */
    protected $users;

    /**
     * @var \Cake\ORM\Table
     */
    protected $tags;

    /**
     * @var \Cake\ORM\Table
     */
    protected $articleTags;

    protected function setUp(): void
    {
        parent::setUp();
        $this->articles = $this->getTableLocator()->get('Articles');
        $this->articles->belongsTo('Users', [
            'foreignKey' => 'author_id',
        ]);
        $this->articles->hasMany('Comments');
        $this->articles->belongsToMany('Tags');

        $this->comments = $this->getTableLocator()->get('Comments');
        $this->users = $this->getTableLocator()->get('Users');
        $this->tags = $this->getTableLocator()->get('Tags');
        $this->articleTags = $this->getTableLocator()->get('ArticlesTags');

        $this->comments->belongsTo('Articles');
        $this->comments->belongsTo('Users');

        $this->articles->setEntityClass(OpenArticleEntity::class);
        $this->comments->setEntityClass(OpenArticleEntity::class);
        $this->users->setEntityClass(OpenArticleEntity::class);
        $this->tags->setEntityClass(OpenArticleEntity::class);
        $this->articleTags->setEntityClass(OpenArticleEntity::class);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        unset($this->articles, $this->comments, $this->users, $this->tags);
    }

    /**
     * Test one() in a simple use.
     */
    public function testOneSimple(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'not_in_schema' => true,
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, []);

        $this->assertInstanceOf(Entity::class, $result);
        $this->assertEquals($data, $result->toArray());
        $this->assertTrue($result->isDirty(), 'Should be a dirty entity.');
        $this->assertTrue($result->isNew(), 'Should be new');
        $this->assertSame('Articles', $result->getSource());
    }

    /**
     * Test that marshalling an entity with numeric key in data array
     */
    public function testOneWithNumericField(): void
    {
        $data = [
            'sample',
            'username' => 'test',
            'password' => 'secret',
            1,
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, []);
        $this->assertSame($data[0], $result->get('0'));
        $this->assertSame($data[1], $result->get('1'));
    }

    /**
     * Test that marshalling an entity with '' for pk values results
     * in no pk value being set.
     */
    public function testOneEmptyStringPrimaryKey(): void
    {
        $data = [
            'id' => '',
            'username' => 'superuser',
            'password' => 'root',
            'created' => new DateTime('2013-10-10 00:00'),
            'updated' => new DateTime('2013-10-10 00:00'),
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, []);

        $this->assertFalse($result->isDirty('id'));
        $this->assertNull($result->id);
    }

    /**
     * Test marshalling datetime/date field.
     */
    public function testOneWithDatetimeField(): void
    {
        $data = [
            'comment' => 'My Comment text',
            'created' => [
                'year' => '2014',
                'month' => '2',
                'day' => 14,
            ],
        ];
        $marshall = new Marshaller($this->comments);
        $result = $marshall->one($data, []);

        $this->assertEquals(new DateTime('2014-02-14 00:00:00'), $result->created);

        $data['created'] = [
            'year' => '2014',
            'month' => '2',
            'day' => 14,
            'hour' => 9,
            'minute' => 25,
            'meridian' => 'pm',
        ];
        $result = $marshall->one($data, []);
        $this->assertEquals(new DateTime('2014-02-14 21:25:00'), $result->created);

        $data['created'] = [
            'year' => '2014',
            'month' => '2',
            'day' => 14,
            'hour' => 9,
            'minute' => 25,
        ];
        $result = $marshall->one($data, []);
        $this->assertEquals(new DateTime('2014-02-14 09:25:00'), $result->created);

        $data['created'] = '2014-02-14 09:25:00';
        $result = $marshall->one($data, []);
        $this->assertEquals(new DateTime('2014-02-14 09:25:00'), $result->created);

        $data['created'] = 1_392_387_900;
        $result = $marshall->one($data, []);
        $this->assertSame($data['created'], $result->created->getTimestamp());
    }

    public function testOneWithFieldMatchingTableAlias(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->getSchema()->addColumn('Articles', ['type' => 'string']);

        $data = ['Articles' => 'a title', 'title' => 'First post', 'body' => 'Content here', 'author_id' => 1];
        $marshall = new Marshaller($articles);
        $result = $marshall->one($data);

        $this->assertEquals($data['Articles'], $result->Articles);
    }

    public function testOneWithGeospatialFields(): void
    {
        $articles = $this->getTableLocator()->get('Articles');
        $articles->getSchema()
            ->addColumn('geo_line', ['type' => 'linestring'])
            ->addColumn('geo_geometry', ['type' => 'geometry'])
            ->addColumn('geo_point', ['type' => 'point'])
            ->addColumn('geo_polygon', ['type' => 'polygon']);

        $data = [
            'geo_line' => 'LINESTRING(0 0,1 1)',
            'geo_geometry' => 'GEOMETRY(15, 25)',
            'geo_point' => 'POINT(10, 15)',
            'geo_polygon' => 'POLYGON(0 0,6 6,6 12,12 0)',
        ];
        $marshall = new Marshaller($articles);
        $result = $marshall->one($data);

        $this->assertEquals($data['geo_line'], $result->geo_line);
        $this->assertEquals($data['geo_geometry'], $result->geo_geometry);
        $this->assertEquals($data['geo_point'], $result->geo_point);
        $this->assertEquals($data['geo_polygon'], $result->geo_polygon);
    }

    /**
     * Ensure that marshalling casts reasonably.
     */
    public function testOneOnlyCastMatchingData(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 'derp',
            'created' => 'fale',
        ];
        $this->articles->setEntityClass(OpenArticleEntity::class);
        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, []);

        $this->assertSame($data['title'], $result->title);
        $this->assertNull($result->author_id, 'No cast on bad data.');
        $this->assertSame($data['created'], $result->created, 'No cast on bad data.');
    }

    /**
     * Test one() follows mass-assignment rules.
     */
    public function testOnePatchableProperties(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'not_in_schema' => true,
        ];
        $this->articles->setEntityClass(ProtectedArticle::class);
        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, []);

        $this->assertInstanceOf(ProtectedArticle::class, $result);
        $this->assertNull($result->author_id);
        $this->assertNull($result->not_in_schema);
    }

    public function testNewEntityStrictGuardForOneCall(): void
    {
        $this->articles->setEntityClass(ProtectedArticle::class);
        $options = ['guard' => GuardMode::Strict];

        $article = $this->articles->newEntity(['title' => 'New'], $options);
        $article->patch(['author_id' => 1]);
        $this->assertSame(['title' => 'New'], $article->toArray());

        $this->expectException(GuardedFieldException::class);
        $this->articles->newEntity(['title' => 'New', 'author_id' => 1], $options);
    }

    public function testNewEntitiesStrictGuardForEachRecord(): void
    {
        $this->articles->setEntityClass(ProtectedArticle::class);

        $this->expectException(GuardedFieldException::class);
        $this->articles->newEntities([['title' => 'First'], ['author_id' => 1]], ['guard' => GuardMode::Strict]);
    }

    public function testNewEntityStrictGuardForAssociation(): void
    {
        $this->expectException(GuardedFieldException::class);
        $this->articles->newEntity(['user' => ['id' => 1]], [
            'associated' => [
                'Users' => ['patchableFields' => ['id' => false], 'guard' => GuardMode::Strict],
            ],
        ]);
    }

    public function testOneStrictGuardAfterValidation(): void
    {
        $this->articles->setEntityClass(ProtectedArticle::class);
        $this->articles->getValidator()->integer('author_id');
        $options = ['guard' => GuardMode::Strict];

        $result = $this->articles->newEntity(['id' => '', 'author_id' => 'invalid', 'title' => 'New'], $options);
        $this->assertSame('New', $result->get('title'));
        $this->assertNotEmpty($result->getError('author_id'));

        $this->expectException(GuardedFieldException::class);
        $this->articles->newEntity(['author_id' => 1], $options);
    }

    /**
     * Entity creation and merging use attributes and honor explicit patching options.
     */
    public function testMarshallingWithPatchableAttributes(): void
    {
        $this->articles->setEntityClass(PatchableArticle::class);

        $article = $this->articles->newEntity(['title' => 'New article', 'body' => 'Guarded']);
        $this->assertSame('New article', $article->get('title'));
        $this->assertFalse($article->has('body'));

        $this->articles->patchEntity($article, ['title' => 'Updated', 'body' => 'Allowed'], [
            'patchableFields' => ['body' => true],
        ]);
        $this->assertSame('Updated', $article->get('title'));
        $this->assertSame('Allowed', $article->get('body'));

        $persistedArticle = $this->articles->get(1);
        $this->assertSame(1, $persistedArticle->get('id'));
        $this->assertFalse($persistedArticle->isPatchable('id'));
    }

    /**
     * Both create and patch validate normalized input and retain the submitted value on failure.
     */
    public function testNormalizeBeforeValidation(): void
    {
        $this->articles->setEntityClass(MarshalledArticle::class);
        $this->articles->getValidator()->notEmptyString('title')->maxLength('title', 5);

        $article = $this->articles->newEntity(['title' => '  hello  ']);
        $this->assertSame([], $article->getErrors());
        $this->assertSame('Hello', $article->get('title'));

        $this->articles->patchEntity($article, ['title' => '   ']);
        $this->assertArrayHasKey('_empty', $article->getError('title'));
        $this->assertSame('   ', $article->getInvalidField('title'));
        $this->assertSame('Hello', $article->get('title'));

        $invalid = $this->articles->newEntity(['title' => '   ']);
        $this->assertSame('   ', $invalid->getInvalidField('title'));
        $this->assertFalse($invalid->has('title'));
    }

    /**
     * Event listeners see the input, while the entity gets the normalized value.
     */
    public function testNormalizeBetweenMarshalEvents(): void
    {
        $this->articles->setEntityClass(MarshalledArticle::class);
        $events = $this->articles->getEventManager();
        $events->on('Model.beforeMarshal', function ($event, $data): void {
            $data['title'] = '  ' . $data['title'] . '  ';
        });
        $events->on('Model.afterMarshal', function ($event, $entity, $data): void {
            $this->assertSame('  title  ', $data['title']);
            $this->assertSame('Title', $entity->get('title'));
        });

        $article = $this->articles->newEntity(['title' => 'title'], ['validate' => false]);
        $this->articles->patchEntity($article, ['title' => 'title'], ['fields' => ['title']]);
    }

    /**
     * Normalization follows the same field selection as assignment.
     */
    public function testNormalizePatchableFields(): void
    {
        $this->articles->setEntityClass(MarshalledArticle::class);
        $this->articles->getValidator()->equals('body', 'lower')->equals('title', '  raw  ');
        $article = $this->articles->newEntity(['title' => '  raw  ', 'body' => 'lower'], [
            'patchableFields' => ['title' => false],
        ]);
        $this->assertSame([], $article->getErrors());
        $this->assertFalse($article->has('body'));
        $this->assertFalse($article->has('title'));

        $this->articles->patchEntity($article, ['body' => 'lower'], [
            'patchableFields' => ['body' => true],
            'validate' => false,
        ]);
        $this->assertSame('LOWER', $article->get('body'));

        $selected = $this->articles->newEntity(['title' => '  raw  ', 'body' => 'lower'], [
            'fields' => ['body'],
            'validate' => false,
        ]);
        $this->assertSame('LOWER', $selected->get('body'));
        $this->assertFalse($selected->has('title'));
    }

    public function testStrictPatchNormalizesNewlyPatchableFieldsBeforeValidation(): void
    {
        $this->articles->setEntityClass(MarshalledArticle::class);
        $this->articles->getValidator()->equals('body', 'EDITED');
        $article = $this->articles->newEmptyEntity();

        $this->articles->patchEntity($article, ['body' => 'edited'], [
            'guard' => GuardMode::Strict,
            'patchableFields' => ['body' => true],
        ]);

        $this->assertSame([], $article->getErrors());
        $this->assertSame('EDITED', $article->get('body'));
    }

    public function testNormalizeWithSingleFieldName(): void
    {
        $this->articles->setEntityClass(MarshalledArticle::class);
        $options = ['fields' => 'title'];
        $article = $this->articles->newEntity(['title' => '  new  ', 'reference' => 'REF-A'], $options);
        $this->assertSame(['title' => 'New'], $article->toArray());

        $this->articles->patchEntity($article, ['title' => '  updated  ', 'reference' => 'REF-B'], $options);
        $this->assertSame(['title' => 'Updated'], $article->toArray());
    }

    public function testNormalizeWithSingleAssociatedFieldName(): void
    {
        $this->articles->setEntityClass(MarshalledArticle::class);
        $comment = $this->comments->newEntity(['article' => ['title' => ' new ', 'reference' => 'REF-A']], [
            'associated' => ['Articles' => ['fields' => 'title']],
        ]);

        $this->assertSame(['title' => 'New'], $comment->article->toArray());
    }

    public function testNormalizeWithDisabledGuard(): void
    {
        $this->articles->setEntityClass(MarshalledArticle::class);
        $this->articles->getValidator()->equals('body', 'NEW');
        $options = ['guard' => GuardMode::Disabled];
        $article = $this->articles->newEntity(['body' => 'new'], $options);
        $this->assertSame([], $article->getErrors());
        $this->assertSame('NEW', $article->get('body'));

        $this->articles->patchEntity($article, ['body' => 'edited'], $options + ['validate' => false]);
        $this->assertSame('EDITED', $article->get('body'));
        $this->assertFalse($article->isPatchable('body'));

        $this->articles->patchEntity($article, ['title' => '  name  ', 'body' => 'new'], $options + ['fields' => 'title']);
        $this->assertSame('Name', $article->get('title'));
        $this->assertSame('EDITED', $article->get('body'));
    }

    /**
     * Direct writes, saves and hydration do not run the marshalling attributes.
     */
    public function testNormalizeOnlyDuringMarshalling(): void
    {
        $this->articles->setEntityClass(MarshalledArticle::class);
        $article = $this->articles->get(1);
        $this->articles->patchEntity($article, ['title' => '  first Article  ']);
        $this->assertFalse($article->isDirty('title'));

        $this->articles->patchEntity($article, ['title' => '  edited  ']);
        $this->articles->saveOrFail($article);
        $this->assertSame('Edited', $this->articles->get(1)->get('title'));

        $article->set('title', '  raw  ');
        $this->articles->saveOrFail($article);
        $this->assertSame('  raw  ', $this->articles->get(1)->get('title'));
    }

    /**
     * Custom callbacks run once in declaration order, including for bulk and associated records.
     */
    public function testNormalizeCustomCallbacks(): void
    {
        $this->articles->setEntityClass(MarshalledArticle::class);
        $records = $this->articles->newEntities([['reference' => ' REF-REF-A '], ['reference' => '0']]);
        $this->assertSame('REF-A', $records[0]->get('reference'));
        $this->assertSame('0', $records[1]->get('reference'));

        $comment = $this->comments->newEntity(['article' => ['reference' => 'REF-B']]);
        $this->assertSame('B', $comment->get('article')->get('reference'));
    }

    /**
     * The current value follows the chain but context data stays as beforeMarshal left it.
     */
    public function testNormalizeWithContext(): void
    {
        $entity = new class extends Entity {
            #[Lowercase]
            public protected(set) string $title;

            #[Using(trim(...))]
            #[Using(static function (string $value, array $context): string {
                return implode('|', [
                    $context['field'],
                    $context['newRecord'] ? 'new' : 'existing',
                    $context['data']['title'],
                    $context['data']['reference'],
                    $value,
                ]);
            })]
            public protected(set) string $reference;
        };
        $this->articles->setEntityClass($entity::class);
        $this->articles->getEventManager()->on('Model.beforeMarshal', function ($event, $data): void {
            $data['title'] = 'Edited';
        });

        $article = $this->articles->newEntity(['title' => 'Original', 'reference' => ' A ']);
        $this->assertSame('edited', $article->get('title'));
        $this->assertSame('reference|new|Edited| A |A', $article->get('reference'));

        $this->articles->patchEntity($article, ['reference' => ' B '], ['validate' => false]);
        $this->assertSame('reference|new|Edited| B |B', $article->get('reference'));

        $existing = $this->articles->get(1);
        $this->articles->patchEntity($existing, ['reference' => ' C '], ['fields' => ['reference']]);
        $this->assertSame('reference|existing|Edited| C |C', $existing->get('reference'));
    }

    /**
     * Only a parameter named $context opts in. Other optional arguments retain their defaults.
     */
    public function testNormalizeOptionalCallbackParameters(): void
    {
        $entity = new class extends Entity {
            #[Using(strtoupper(...))]
            #[Using(static function (string $value, string $suffix = '!'): string {
                return $value . $suffix;
            })]
            public protected(set) string $title;
        };
        $this->articles->setEntityClass($entity::class);
        $article = $this->articles->newEntity(['title' => 'title']);
        $this->assertSame('TITLE!', $article->get('title'));
    }

    /**
     * Only strings are processed. Missing fields are left out, even on patch.
     */
    public function testNormalizeInputTypes(): void
    {
        $entity = new class extends Entity {
            #[Using(static function (string $value): string {
                return '[' . $value . ']';
            })]
            public protected(set) mixed $reference;
        };
        $this->articles->setEntityClass($entity::class);

        $article = $this->articles->newEntity([]);
        $this->assertFalse($article->has('reference'));
        foreach ([null, false, 0, ['invalid']] as $value) {
            $this->articles->patchEntity($article, ['reference' => $value]);
            $this->assertSame($value, $article->get('reference'));
        }
        $this->articles->patchEntity($article, ['reference' => '0']);
        $this->assertSame('[0]', $article->get('reference'));
        $this->articles->patchEntity($article, ['reference' => '']);
        $this->assertSame('[]', $article->get('reference'));
    }

    /**
     * A misconfigured callback must not silently coerce its result to a string.
     */
    public function testNormalizeRejectsInvalidReturnType(): void
    {
        $entity = new class extends Entity {
            #[Using(strlen(...))]
            public protected(set) string $title;
        };
        $this->articles->setEntityClass($entity::class);

        $this->expectException(TypeError::class);
        $this->articles->newEntity(['title' => 'Article']);
    }

    /**
     * Normalizer exceptions propagate even if validation is disabled.
     */
    public function testNormalizeCallbackException(): void
    {
        $entity = new class extends Entity {
            #[Using(static function (string $value): string {
                throw new InvalidArgumentException('Cannot normalize ' . $value);
            })]
            public protected(set) string $title;
        };
        $this->articles->setEntityClass($entity::class);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot normalize title');
        $this->articles->patchEntity($entity, ['title' => 'title'], ['validate' => false]);
    }

    /**
     * A child can replace a normalizer while retaining other inherited attributes.
     */
    public function testNormalizeInheritedProperties(): void
    {
        $entity = new class extends MarshalledArticle {
            #[Lowercase]
            public protected(set) string $title;
        };
        $this->articles->setEntityClass($entity::class);
        $article = $this->articles->newEntity(['title' => ' A ', 'reference' => 'REF-A']);
        $this->assertSame(' a ', $article->get('title'));
        $this->assertSame('A', $article->get('reference'));
    }

    /**
     * Matching and assigning a primary key must agree on its value.
     */
    public function testNormalizeSkipsPrimaryKeys(): void
    {
        $entity = new class extends Entity {
            #[Using(strrev(...))]
            public protected(set) int $id;
        };
        $this->articles->setEntityClass($entity::class);
        $article = $this->articles->newEntity(['id' => '12']);
        $this->assertSame(12, $article->get('id'));
    }

    /**
     * Test one() supports patchableFields option
     */
    public function testOnePatchableFieldsOption(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'not_in_schema' => true,
        ];
        $this->articles->setEntityClass(ProtectedArticle::class);

        $marshall = new Marshaller($this->articles);

        $result = $marshall->one($data, ['patchableFields' => ['body' => false]]);
        $this->assertNull($result->body);

        $result = $marshall->one($data, ['patchableFields' => ['author_id' => true]]);
        $this->assertSame($data['author_id'], $result->author_id);
        $this->assertNull($result->not_in_schema);

        $result = $marshall->one($data, ['patchableFields' => ['*' => true]]);
        $this->assertSame($data['author_id'], $result->author_id);
        $this->assertTrue($result->not_in_schema);
    }

    /**
     * Test one() with an invalid association
     */
    public function testOneInvalidAssociation(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot marshal data for `Derp` association. It is not associated with `Articles`.');
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'derp' => [
                'id' => 1,
                'username' => 'mark',
            ],
        ];
        $marshall = new Marshaller($this->articles);
        $marshall->one($data, [
            'associated' => ['Derp'],
        ]);
    }

    /**
     * Test that one() correctly handles an association beforeMarshal
     * making the association empty.
     */
    public function testOneAssociationBeforeMarshalMutation(): void
    {
        $users = $this->getTableLocator()->get('Users');
        $articles = $this->getTableLocator()->get('Articles');

        $users->hasOne('Articles', [
            'foreignKey' => 'author_id',
        ]);
        $articles->getEventManager()->on('Model.beforeMarshal', function ($event, $data, $options): void {
            // Blank the association, so it doesn't become dirty.
            unset($data['not_a_real_field']);
        });

        $data = [
            'username' => 'Jen',
            'article' => [
                'not_a_real_field' => 'whatever',
            ],
        ];
        $marshall = new Marshaller($users);
        $entity = $marshall->one($data, ['associated' => ['Articles']]);
        $this->assertTrue($entity->isDirty('username'));
        $this->assertFalse($entity->isDirty('article'));

        // Ensure consistency with merge()
        $entity = new Entity([
            'username' => 'Jenny',
        ]);
        // Make the entity think it is new.
        $entity->setPatchable('*', true);
        $entity->clean();
        $entity = $marshall->merge($entity, $data, ['associated' => ['Articles']]);
        $this->assertTrue($entity->isDirty('username'));
        $this->assertFalse($entity->isDirty('article'));
    }

    /**
     * Test one() supports patchableFields option for associations
     */
    public function testOnePatchableFieldsOptionForAssociations(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'user' => [
                'id' => 1,
                'username' => 'mark',
            ],
        ];
        $this->articles->setEntityClass(ProtectedArticle::class);
        $this->users->setEntityClass(ProtectedArticle::class);

        $marshall = new Marshaller($this->articles);

        $result = $marshall->one($data, [
            'associated' => [
                'Users' => ['patchableFields' => ['id' => true]],
            ],
            'patchableFields' => ['body' => false, 'user' => true],
        ]);
        $this->assertNull($result->body);
        $this->assertNull($result->user->username);
        $this->assertSame(1, $result->user->id);
    }

    /**
     * test one() with a wrapping model name.
     */
    public function testOneWithAdditionalName(): void
    {
        $data = [
            'title' => 'Original Title',
            'Articles' => [
                'title' => 'My title',
                'body' => 'My content',
                'author_id' => 1,
                'not_in_schema' => true,
                'user' => [
                    'username' => 'mark',
                ],
            ],
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, ['associated' => ['Users']]);

        $this->assertInstanceOf(Entity::class, $result);
        $this->assertTrue($result->isDirty(), 'Should be a dirty entity.');
        $this->assertTrue($result->isNew(), 'Should be new');
        $this->assertFalse($result->has('Articles'), 'No prefixed field.');
        $this->assertSame($data['title'], $result->title, 'Data from prefix should be merged.');
        $this->assertSame($data['Articles']['user']['username'], $result->user->username);
    }

    /**
     * test one() with association data.
     */
    public function testOneAssociationsSingle(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'comments' => [
                ['comment' => 'First post', 'user_id' => 2],
                ['comment' => 'Second post', 'user_id' => 2],
            ],
            'user' => [
                'username' => 'mark',
                'password' => 'secret',
            ],
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, ['associated' => ['Users']]);

        $this->assertSame($data['title'], $result->title);
        $this->assertSame($data['body'], $result->body);
        $this->assertSame($data['author_id'], $result->author_id);

        $this->assertIsArray($result->comments);
        $this->assertEquals($data['comments'], $result->comments);
        $this->assertTrue($result->isDirty('comments'));

        $this->assertInstanceOf(Entity::class, $result->user);
        $this->assertTrue($result->isDirty('user'));
        $this->assertSame($data['user']['username'], $result->user->username);
        $this->assertSame($data['user']['password'], $result->user->password);
    }

    /**
     * test one() with association data.
     */
    public function testOneAssociationsMany(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'comments' => [
                ['comment' => 'First post', 'user_id' => 2],
                ['comment' => 'Second post', 'user_id' => 2],
            ],
            'user' => [
                'username' => 'mark',
                'password' => 'secret',
            ],
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, ['associated' => ['Comments']]);

        $this->assertSame($data['title'], $result->title);
        $this->assertSame($data['body'], $result->body);
        $this->assertSame($data['author_id'], $result->author_id);

        $this->assertIsArray($result->comments);
        $this->assertCount(2, $result->comments);
        $this->assertInstanceOf(Entity::class, $result->comments[0]);
        $this->assertInstanceOf(Entity::class, $result->comments[1]);
        $this->assertSame($data['comments'][0]['comment'], $result->comments[0]->comment);

        $this->assertIsArray($result->user);
        $this->assertEquals($data['user'], $result->user);
    }

    public function testOneBelongsToManyLoadsOnlyMatchingCompositeKeys(): void
    {
        $this->users->belongsToMany('ArticlesTags', ['targetForeignKey' => ['article_id', 'tag_id']]);
        $this->articleTags->getEventManager()->on('Model.beforeFind', function (EventInterface $event, $query): void {
            $query->formatResults(function ($results) {
                // Check the rows before the marshaller discards unrelated records.
                $this->assertCount(2, $results);

                return $results;
            });
        });

        $data = [
            'articles_tags' => [
                ['article_id' => 1, 'tag_id' => 2],
                ['article_id' => 2, 'tag_id' => 1],
            ],
        ];
        $marshaller = new Marshaller($this->users);
        $user = $marshaller->one($data, ['associated' => ['ArticlesTags']]);

        $this->assertSame($data, $user->toArray());
    }

    /**
     * Test building the _joinData entity for belongstomany associations.
     */
    public function testOneBelongsToManyJoinData(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'tags' => [
                ['tag' => 'news', '_joinData' => ['active' => 1]],
                ['tag' => 'cakephp', '_joinData' => ['active' => 0]],
            ],
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, [
            'associated' => ['Tags'],
        ]);

        $this->assertSame($data['title'], $result->title);
        $this->assertSame($data['body'], $result->body);

        $this->assertIsArray($result->tags);
        $this->assertInstanceOf(Entity::class, $result->tags[0]);
        $this->assertSame($data['tags'][0]['tag'], $result->tags[0]->tag);

        $this->assertInstanceOf(
            Entity::class,
            $result->tags[0]->_joinData,
            '_joinData should be an entity.',
        );
        $this->assertSame(
            $data['tags'][0]['_joinData']['active'],
            $result->tags[0]->_joinData->active,
            '_joinData should be an entity.',
        );
    }

    /**
     * Test that the onlyIds option restricts to only accepting ids for belongs to many associations.
     */
    public function testOneBelongsToManyOnlyIdsRejectArray(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'tags' => [
                ['tag' => 'news'],
                ['tag' => 'cakephp'],
            ],
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, [
            'associated' => ['Tags' => ['onlyIds' => true]],
        ]);
        $this->assertEmpty($result->tags, 'Only ids should be marshalled.');
    }

    /**
     * Test that the onlyIds option restricts to only accepting ids for belongs to many associations.
     */
    public function testOneBelongsToManyOnlyIdsWithIds(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'tags' => [
                '_ids' => [1, 2],
                ['tag' => 'news'],
            ],
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, [
            'associated' => ['Tags' => ['onlyIds' => true]],
        ]);
        $this->assertCount(2, $result->tags, 'Ids should be marshalled.');
    }

    /**
     * Test marshalling nested associations on the _joinData structure.
     */
    public function testOneBelongsToManyJoinDataAssociated(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'tags' => [
                [
                    'tag' => 'news',
                    '_joinData' => [
                        'active' => 1,
                        'user' => ['username' => 'Bill'],
                    ],
                ],
                [
                    'tag' => 'cakephp',
                    '_joinData' => [
                        'active' => 0,
                        'user' => ['username' => 'Mark'],
                    ],
                ],
            ],
        ];

        $articlesTags = $this->getTableLocator()->get('ArticlesTags');
        $articlesTags->belongsTo('Users');

        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, ['associated' => ['Tags._joinData.Users']]);
        $this->assertInstanceOf(
            Entity::class,
            $result->tags[0]->_joinData->user,
            'joinData should contain a user entity.',
        );
        $this->assertSame('Bill', $result->tags[0]->_joinData->user->username);
        $this->assertInstanceOf(
            Entity::class,
            $result->tags[1]->_joinData->user,
            'joinData should contain a user entity.',
        );
        $this->assertSame('Mark', $result->tags[1]->_joinData->user->username);

        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'tags' => [
                [
                    'tag' => 'news',
                    'junction' => [
                        'active' => 1,
                        'user' => ['username' => 'Bill'],
                    ],
                ],
                [
                    'tag' => 'cakephp',
                    'junction' => [
                        'active' => 0,
                        'user' => ['username' => 'Mark'],
                    ],
                ],
            ],
        ];

        $this->articles->Tags->setJunctionProperty('junction');

        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, ['associated' => ['Tags.junction.Users']]);
        $this->assertInstanceOf(
            Entity::class,
            $result->tags[0]->junction->user,
            'junction should contain a user entity.',
        );
    }

    /**
     * Test one() with with id and _joinData.
     */
    public function testOneBelongsToManyJoinDataAssociatedWithIds(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'tags' => [
                3 => [
                    'id' => 1,
                    '_joinData' => [
                        'active' => 1,
                        'user' => ['username' => 'MyLux'],
                    ],
                ],
                5 => [
                    'id' => 2,
                    '_joinData' => [
                        'active' => 0,
                        'user' => ['username' => 'IronFall'],
                    ],
                ],
            ],
        ];

        $articlesTags = $this->getTableLocator()->get('ArticlesTags');
        $tags = $this->getTableLocator()->get('Tags');
        $t1 = $tags->find('all')->where(['id' => 1])->first();
        $t2 = $tags->find('all')->where(['id' => 2])->first();
        $articlesTags->belongsTo('Users');

        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, ['associated' => ['Tags._joinData.Users']]);
        $this->assertInstanceOf(
            Entity::class,
            $result->tags[0],
        );
        $this->assertInstanceOf(
            Entity::class,
            $result->tags[1],
        );

        $this->assertInstanceOf(
            Entity::class,
            $result->tags[0]->_joinData->user,
        );

        $this->assertInstanceOf(
            Entity::class,
            $result->tags[1]->_joinData->user,
        );
        $this->assertFalse($result->tags[0]->isNew(), 'Should not be new, as id is in db.');
        $this->assertFalse($result->tags[1]->isNew(), 'Should not be new, as id is in db.');
        $this->assertEquals($t1->tag, $result->tags[0]->tag);
        $this->assertEquals($t2->tag, $result->tags[1]->tag);
        $this->assertSame($data['tags'][3]['_joinData']['user']['username'], $result->tags[0]->_joinData->user->username);
        $this->assertSame($data['tags'][5]['_joinData']['user']['username'], $result->tags[1]->_joinData->user->username);
    }

    /**
     * Test belongsToMany association with mixed data and _joinData
     */
    public function testOneBelongsToManyWithMixedJoinData(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'tags' => [
                [
                    'id' => 1,
                    '_joinData' => [
                        'active' => 0,
                    ],
                ],
                [
                    'name' => 'tag5',
                    '_joinData' => [
                        'active' => 1,
                    ],
                ],
            ],
        ];
        $marshall = new Marshaller($this->articles);

        $result = $marshall->one($data, ['associated' => ['Tags._joinData']]);

        $this->assertSame($data['tags'][0]['id'], $result->tags[0]->id);
        $this->assertSame($data['tags'][1]['name'], $result->tags[1]->name);
        $this->assertSame(0, $result->tags[0]->_joinData->active);
        $this->assertSame(1, $result->tags[1]->_joinData->active);
    }

    public function testOneBelongsToManyWithNestedAssociations(): void
    {
        $this->tags->belongsToMany('Articles');
        $data = [
            'name' => 'new tag',
            'articles' => [
                // This nested article exists, and we want to update it.
                [
                    'id' => 1,
                    'title' => 'New tagged article',
                    'body' => 'New tagged article',
                    'user' => [
                        'id' => 1,
                        'username' => 'newuser',
                    ],
                    'comments' => [
                        ['comment' => 'New comment', 'user_id' => 1],
                        ['comment' => 'Second comment', 'user_id' => 1],
                    ],
                ],
            ],
        ];
        $marshaller = new Marshaller($this->tags);
        $tag = $marshaller->one($data, ['associated' => ['Articles.Users', 'Articles.Comments']]);

        $this->assertNotEmpty($tag->articles);
        $this->assertCount(1, $tag->articles);
        $this->assertTrue($tag->isDirty('articles'), 'Updated prop should be dirty');
        $this->assertInstanceOf(Entity::class, $tag->articles[0]);
        $this->assertSame('New tagged article', $tag->articles[0]->title);
        $this->assertFalse($tag->articles[0]->isNew());

        $this->assertNotEmpty($tag->articles[0]->user);
        $this->assertInstanceOf(Entity::class, $tag->articles[0]->user);
        $this->assertTrue($tag->articles[0]->isDirty('user'), 'Updated prop should be dirty');
        $this->assertSame('newuser', $tag->articles[0]->user->username);
        $this->assertTrue($tag->articles[0]->user->isNew());

        $this->assertNotEmpty($tag->articles[0]->comments);
        $this->assertCount(2, $tag->articles[0]->comments);
        $this->assertTrue($tag->articles[0]->isDirty('comments'), 'Updated prop should be dirty');
        $this->assertInstanceOf(Entity::class, $tag->articles[0]->comments[0]);
        $this->assertTrue($tag->articles[0]->comments[0]->isNew());
        $this->assertTrue($tag->articles[0]->comments[1]->isNew());
    }

    /**
     * Same test as @see testOneBelongsToManyWithNestedAssociations
     * just without using dot notation in the marshalling process
     */
    public function testOneBelongsToManyWithNestedAssociationsWithoutDotNotation(): void
    {
        $this->tags->belongsToMany('Articles');
        $data = [
            'name' => 'new tag',
            'articles' => [
                // This nested article exists, and we want to update it.
                [
                    'id' => 1,
                    'title' => 'New tagged article',
                    'body' => 'New tagged article',
                    'user' => [
                        'id' => 1,
                        'username' => 'newuser',
                    ],
                    'comments' => [
                        ['comment' => 'New comment', 'user_id' => 1],
                        ['comment' => 'Second comment', 'user_id' => 1],
                    ],
                ],
            ],
        ];
        $marshaller = new Marshaller($this->tags);
        $tag = $marshaller->one($data, ['associated' => ['Articles' => ['associated' => ['Users', 'Comments']]]]);

        $this->assertNotEmpty($tag->articles);
        $this->assertCount(1, $tag->articles);
        $this->assertTrue($tag->isDirty('articles'), 'Updated prop should be dirty');
        $this->assertInstanceOf(Entity::class, $tag->articles[0]);
        $this->assertSame('New tagged article', $tag->articles[0]->title);
        $this->assertFalse($tag->articles[0]->isNew());

        $this->assertNotEmpty($tag->articles[0]->user);
        $this->assertInstanceOf(Entity::class, $tag->articles[0]->user);
        $this->assertTrue($tag->articles[0]->isDirty('user'), 'Updated prop should be dirty');
        $this->assertSame('newuser', $tag->articles[0]->user->username);
        $this->assertTrue($tag->articles[0]->user->isNew());

        $this->assertNotEmpty($tag->articles[0]->comments);
        $this->assertCount(2, $tag->articles[0]->comments);
        $this->assertTrue($tag->articles[0]->isDirty('comments'), 'Updated prop should be dirty');
        $this->assertInstanceOf(Entity::class, $tag->articles[0]->comments[0]);
        $this->assertTrue($tag->articles[0]->comments[0]->isNew());
        $this->assertTrue($tag->articles[0]->comments[1]->isNew());

        $tag = $marshaller->one($data, ['associated' => ['Articles' => ['Users', 'Comments']]]);

        $this->assertInstanceOf(Entity::class, $tag->articles[0]->user);
        $this->assertSame('newuser', $tag->articles[0]->user->username);
        $this->assertCount(2, $tag->articles[0]->comments);
    }

    /**
     * Test marshalling contain-style nested associations mixed with options.
     */
    public function testOneContainStyleNestedAssociationsWithOptions(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'comments' => [
                [
                    'comment' => 'First comment',
                    'article_id' => 1,
                    'user' => [
                        'username' => 'mark',
                    ],
                ],
            ],
        ];
        $marshaller = new Marshaller($this->articles);
        $article = $marshaller->one($data, [
            'associated' => [
                'Comments' => [
                    'fields' => ['comment', 'user'],
                    'Users',
                ],
            ],
        ]);

        $this->assertCount(1, $article->comments);
        $this->assertSame('First comment', $article->comments[0]->comment);
        $this->assertNull($article->comments[0]->article_id);
        $this->assertInstanceOf(Entity::class, $article->comments[0]->user);
        $this->assertSame('mark', $article->comments[0]->user->username);
    }

    /**
     * Test belongsToMany association with mixed data and _joinData
     */
    public function testBelongsToManyAddingNewExisting(): void
    {
        $this->tags->setEntityClass(OpenTag::class);
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'tags' => [
                [
                    'id' => 1,
                    '_joinData' => [
                        'active' => 0,
                    ],
                ],
            ],
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, ['associated' => ['Tags._joinData']]);
        $data = [
            'title' => 'New Title',
            'tags' => [
                [
                    'id' => 1,
                    '_joinData' => [
                        'active' => 0,
                    ],
                ],
                [
                    'id' => 2,
                    '_joinData' => [
                        'active' => 1,
                    ],
                ],
            ],
        ];
        $result = $marshall->merge($result, $data, ['associated' => ['Tags._joinData']]);

        $this->assertSame($data['title'], $result->title);
        $this->assertSame($data['tags'][0]['id'], $result->tags[0]->id);
        $this->assertSame($data['tags'][1]['id'], $result->tags[1]->id);
        $this->assertNotEmpty($result->tags[0]->_joinData);
        $this->assertNotEmpty($result->tags[1]->_joinData);
        $this->assertTrue($result->isDirty('tags'), 'Modified prop should be dirty');
        $this->assertSame(0, $result->tags[0]->_joinData->active);
        $this->assertSame(1, $result->tags[1]->_joinData->active);

        $entity = new Entity();
        $entity->requireFieldPresence(true);
        // MissingPropertyException should not be thrown for `tags` field
        $marshall->merge($entity, $data, ['associated' => ['Tags._joinData']]);

        $inner = new Entity(['id' => 1]);
        $inner->requireFieldPresence(true);
        $entity = new Entity([
            'tags' => [
                $inner,
            ],
        ]);
        $entity->requireFieldPresence(true);
        // MissingPropertyException should not be thrown for `_joinData` field
        $marshall->merge($entity, $data, ['associated' => ['Tags._joinData']]);
    }

    /**
     * Test belongsToMany association with mixed data and _joinData
     */
    public function testBelongsToManyWithMixedJoinDataOutOfOrder(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'tags' => [
                [
                    'name' => 'tag5',
                    '_joinData' => [
                        'active' => 1,
                    ],
                ],
                [
                    'id' => 1,
                    '_joinData' => [
                        'active' => 0,
                    ],
                ],
                [
                    'name' => 'tag3',
                    '_joinData' => [
                        'active' => 1,
                    ],
                ],
            ],
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, ['associated' => ['Tags._joinData']]);

        $this->assertSame($data['tags'][0]['name'], $result->tags[0]->name);
        $this->assertSame($data['tags'][1]['id'], $result->tags[1]->id);
        $this->assertSame($data['tags'][2]['name'], $result->tags[2]->name);

        $this->assertSame(1, $result->tags[0]->_joinData->active);
        $this->assertSame(0, $result->tags[1]->_joinData->active);
        $this->assertSame(1, $result->tags[2]->_joinData->active);
    }

    /**
     * Test belongsToMany association with scalars
     */
    public function testBelongsToManyInvalidData(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'tags' => [
                'id' => 1,
            ],
        ];

        $article = $this->articles->newEntity($data, [
            'associated' => ['Tags'],
        ]);
        $this->assertEmpty($article->tags, 'No entity should be created');

        $data['tags'] = 1;
        $article = $this->articles->newEntity($data, [
            'associated' => ['Tags'],
        ]);
        $this->assertEmpty($article->tags, 'No entity should be created');
    }

    /**
     * Test belongsToMany association with mixed data array
     */
    public function testBelongsToManyWithMixedData(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'tags' => [
                [
                    'name' => 'tag4',
                ],
                [
                    'name' => 'tag5',
                ],
                [
                    'id' => 1,
                ],
            ],
        ];

        $tags = $this->getTableLocator()->get('Tags');

        $marshaller = new Marshaller($this->articles);
        $article = $marshaller->one($data, ['associated' => ['Tags']]);

        $this->assertSame($data['tags'][0]['name'], $article->tags[0]->name);
        $this->assertSame($data['tags'][1]['name'], $article->tags[1]->name);
        $this->assertEquals($article->tags[2], $tags->get(1));

        $this->assertTrue($article->tags[0]->isNew());
        $this->assertTrue($article->tags[1]->isNew());
        $this->assertFalse($article->tags[2]->isNew());

        $tagCount = $tags->find()->count();
        $this->articles->save($article);

        $this->assertSame($tagCount + 2, $tags->find()->count());
    }

    /**
     * Test belongsToMany association with the ForceNewTarget to force saving
     * new records on the target tables with BTM relationships when the primaryKey(s)
     * of the target table is specified.
     */
    public function testBelongsToManyWithForceNew(): void
    {
        $data = [
            'title' => 'Fourth Article',
            'body' => 'Fourth Article Body',
            'author_id' => 1,
            'tags' => [
                [
                    'id' => 3,
                ],
                [
                    'id' => 4,
                    'name' => 'tag4',
                ],
            ],
        ];

        $marshaller = new Marshaller($this->articles);
        $article = $marshaller->one($data, [
            'associated' => ['Tags'],
            'forceNew' => true,
        ]);

        $this->assertFalse($article->tags[0]->isNew(), 'The tag should not be new');
        $this->assertTrue($article->tags[1]->isNew(), 'The tag should be new');
        $this->assertSame('tag4', $article->tags[1]->name, 'Property should match request data.');
    }

    /**
     * Test HasMany association with _ids attribute
     */
    public function testOneHasManyWithIds(): void
    {
        $data = [
            'title' => 'article',
            'body' => 'some content',
            'comments' => [
                '_ids' => [1, 2],
            ],
        ];

        $marshaller = new Marshaller($this->articles);
        $article = $marshaller->one($data, ['associated' => ['Comments']]);

        $this->assertEquals($article->comments[0], $this->comments->get(1));
        $this->assertEquals($article->comments[1], $this->comments->get(2));
    }

    /**
     * Test that the onlyIds option restricts to only accepting ids for hasmany associations.
     */
    public function testOneHasManyOnlyIdsRejectArray(): void
    {
        $data = [
            'title' => 'article',
            'body' => 'some content',
            'comments' => [
                ['comment' => 'first comment'],
                ['comment' => 'second comment'],
            ],
        ];

        $marshaller = new Marshaller($this->articles);
        $article = $marshaller->one($data, [
            'associated' => ['Comments' => ['onlyIds' => true]],
        ]);
        $this->assertEmpty($article->comments);
    }

    /**
     * Test that the onlyIds option restricts to only accepting ids for hasmany associations.
     */
    public function testOneHasManyOnlyIdsWithIds(): void
    {
        $data = [
            'title' => 'article',
            'body' => 'some content',
            'comments' => [
                '_ids' => [1, 2],
                ['comment' => 'first comment'],
            ],
        ];

        $marshaller = new Marshaller($this->articles);
        $article = $marshaller->one($data, [
            'associated' => ['Comments' => ['onlyIds' => true]],
        ]);
        $this->assertCount(2, $article->comments);
    }

    /**
     * Test HasMany association with invalid data
     */
    public function testOneHasManyInvalidData(): void
    {
        $data = [
            'title' => 'new title',
            'body' => 'some content',
            'comments' => [
                'id' => 1,
            ],
        ];

        $marshaller = new Marshaller($this->articles);
        $article = $marshaller->one($data, ['associated' => ['Comments']]);
        $this->assertEmpty($article->comments);

        $data['comments'] = 1;
        $article = $marshaller->one($data, ['associated' => ['Comments']]);
        $this->assertEmpty($article->comments);
    }

    /**
     * Test one() with deeper associations.
     */
    public function testOneDeepAssociations(): void
    {
        $data = [
            'comment' => 'First post',
            'user_id' => 2,
            'article' => [
                'title' => 'Article title',
                'body' => 'Article body',
                'user' => [
                    'username' => 'mark',
                    'password' => 'secret',
                ],
            ],
        ];
        $marshall = new Marshaller($this->comments);
        $result = $marshall->one($data, ['associated' => ['Articles.Users']]);

        $this->assertSame(
            $data['article']['title'],
            $result->article->title,
        );
        $this->assertSame(
            $data['article']['user']['username'],
            $result->article->user->username,
        );
    }

    /**
     * Test many() with a simple set of data.
     */
    public function testManySimple(): void
    {
        $data = [
            ['comment' => 'First post', 'user_id' => 2],
            ['comment' => 'Second post', 'user_id' => 2],
        ];
        $marshall = new Marshaller($this->comments);
        $result = $marshall->many($data);

        $this->assertCount(2, $result);
        $this->assertInstanceOf(Entity::class, $result[0]);
        $this->assertInstanceOf(Entity::class, $result[1]);
        $this->assertSame($data[0]['comment'], $result[0]->comment);
        $this->assertSame($data[1]['comment'], $result[1]->comment);
    }

    /**
     * Test many() with some invalid data
     */
    public function testManyInvalidData(): void
    {
        $data = [
            ['id' => 2, 'comment' => 'Changed 2', 'user_id' => 2],
            ['id' => 1, 'comment' => 'Changed 1', 'user_id' => 1],
            '_csrfToken' => 'abc123',
        ];
        $marshall = new Marshaller($this->comments);
        $result = $marshall->many($data);

        $this->assertCount(2, $result);
    }

    /**
     * test many() with nested associations.
     */
    public function testManyAssociations(): void
    {
        $data = [
            [
                'comment' => 'First post',
                'user_id' => 2,
                'user' => [
                    'username' => 'mark',
                ],
            ],
            [
                'comment' => 'Second post',
                'user_id' => 2,
                'user' => [
                    'username' => 'jose',
                ],
            ],
        ];
        $marshall = new Marshaller($this->comments);
        $result = $marshall->many($data, ['associated' => ['Users']]);

        $this->assertCount(2, $result);
        $this->assertInstanceOf(Entity::class, $result[0]);
        $this->assertInstanceOf(Entity::class, $result[1]);
        $this->assertSame(
            $data[0]['user']['username'],
            $result[0]->user->username,
        );
        $this->assertSame(
            $data[1]['user']['username'],
            $result[1]->user->username,
        );
    }

    /**
     * Test if exception is raised when called with [associated => NonExistentAssociation]
     * Previously such association were simply ignored
     */
    public function testManyInvalidAssociation(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $data = [
            [
                'comment' => 'First post',
                'user_id' => 2,
                'user' => [
                    'username' => 'mark',
                ],
            ],
            [
                'comment' => 'Second post',
                'user_id' => 2,
                'user' => [
                    'username' => 'jose',
                ],
            ],
        ];
        $marshall = new Marshaller($this->comments);
        $marshall->many($data, ['associated' => ['Users', 'People']]);
    }

    /**
     * Test generating a list of entities from a list of ids.
     */
    public function testOneGenerateBelongsToManyEntitiesFromIds(): void
    {
        $data = [
            'title' => 'Haz tags',
            'body' => 'Some content here',
            'tags' => ['_ids' => ''],
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, ['associated' => ['Tags']]);
        $this->assertCount(0, $result->tags);

        $data = [
            'title' => 'Haz tags',
            'body' => 'Some content here',
            'tags' => ['_ids' => false],
        ];
        $result = $marshall->one($data, ['associated' => ['Tags']]);
        $this->assertCount(0, $result->tags);

        $data = [
            'title' => 'Haz tags',
            'body' => 'Some content here',
            'tags' => ['_ids' => null],
        ];
        $result = $marshall->one($data, ['associated' => ['Tags']]);
        $this->assertCount(0, $result->tags);

        $data = [
            'title' => 'Haz tags',
            'body' => 'Some content here',
            'tags' => ['_ids' => []],
        ];
        $result = $marshall->one($data, ['associated' => ['Tags']]);
        $this->assertCount(0, $result->tags);

        $data = [
            'title' => 'Haz tags',
            'body' => 'Some content here',
            'tags' => ['_ids' => [1, 2, 3]],
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, ['associated' => ['Tags']]);

        $this->assertCount(3, $result->tags);
        $this->assertInstanceOf(Entity::class, $result->tags[0]);
        $this->assertInstanceOf(Entity::class, $result->tags[1]);
        $this->assertInstanceOf(Entity::class, $result->tags[2]);
    }

    /**
     * Test merge() in a simple use.
     */
    public function testMergeSimple(): void
    {
        $data = [
            'title' => 'My title',
            'author_id' => 1,
            'not_in_schema' => true,
        ];
        $marshall = new Marshaller($this->articles);
        $entity = new Entity([
            'title' => 'Foo',
            'body' => 'My Content',
        ]);
        $entity->setPatchable('*', true);
        $entity->setNew(false);
        $entity->clean();
        $result = $marshall->merge($entity, $data, []);

        $this->assertSame($entity, $result);
        $this->assertEquals($data + ['body' => 'My Content'], $result->toArray());
        $this->assertTrue($result->isDirty(), 'Should be a dirty entity.');
        $this->assertFalse($result->isNew(), 'Should not change the entity state');

        $entity = new Entity();
        $entity->requireFieldPresence(true);
        // MissingPropertyException should not be thrown
        $marshall->merge($entity, $data, []);
    }

    /**
     * Test merge() with patchableFields options
     */
    public function testMergePatchableFields(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'New content',
            'author_id' => 1,
            'not_in_schema' => true,
        ];
        $marshall = new Marshaller($this->articles);
        $entity = new Entity([
            'title' => 'Foo',
            'body' => 'My Content',
        ]);
        $entity->setPatchable('*', false);
        $entity->setNew(false);
        $entity->clean();
        $result = $marshall->merge($entity, $data, ['patchableFields' => ['body' => true]]);

        $this->assertSame($entity, $result);
        $this->assertEquals(['title' => 'Foo', 'body' => 'New content'], $result->toArray());
        $this->assertTrue($entity->isPatchable('body'));
    }

    public function testMergeSkipsGuardedLoadedAssociation(): void
    {
        $this->articles->setEntityClass(PatchableArticle::class);
        $user = new Entity(['username' => 'original'], ['markClean' => true]);
        $article = new PatchableArticle(['user' => $user], ['markClean' => true]);
        $data = ['title' => 'Updated', 'user' => ['username' => 'changed']];

        $this->articles->patchEntity($article, $data);

        $this->assertSame('Updated', $article->title);
        $this->assertSame('original', $user->username);
        $this->assertFalse($user->isDirty());
        $this->assertFalse($article->isDirty('user'));

        $this->articles->patchEntity($article, $data, ['patchableFields' => ['user' => true]]);
        $this->assertSame('changed', $user->username);
    }

    public function testTableGuardModesAreScopedToOneCall(): void
    {
        $this->articles->setEntityClass(ProtectedArticle::class);
        $entity = $this->articles->newEntity(['author_id' => 1], ['guard' => GuardMode::Disabled]);
        $this->assertSame(1, $entity->get('author_id'));

        $this->articles->patchEntity($entity, ['author_id' => 2], ['guard' => GuardMode::Silent]);
        $this->assertSame(1, $entity->get('author_id'));

        $this->articles->patchEntity($entity, ['author_id' => 2], ['guard' => GuardMode::Disabled]);
        $this->assertSame(2, $entity->get('author_id'));
        $this->assertFalse($entity->isPatchable('author_id'));
    }

    public function testPatchEntitiesStrictGuardForMatchedRecord(): void
    {
        $entity = $this->articles->newEntity(['id' => 1]);
        $entity->setPatchable('author_id', false);

        $this->expectException(GuardedFieldException::class);
        $this->articles->patchEntities([$entity], [['id' => 1, 'author_id' => 2]], ['guard' => GuardMode::Strict]);
    }

    public function testMergeStrictGuardWithOverrides(): void
    {
        $this->articles->setEntityClass(ProtectedArticle::class);
        $entity = $this->articles->newEmptyEntity();
        $options = ['guard' => GuardMode::Strict];

        $this->articles->patchEntity($entity, ['author_id' => 1], $options + ['patchableFields' => ['author_id' => true]]);
        $this->assertSame(1, $entity->get('author_id'));

        $this->expectException(GuardedFieldException::class);
        $this->articles->patchEntity($entity, ['title' => 'New'], $options + ['patchableFields' => ['title' => false]]);
    }

    public function testInvalidGuardLeavesLoadedAssociationUntouched(): void
    {
        $user = new Entity(['username' => 'original'], ['markClean' => true]);
        $article = new Entity(['user' => $user], ['markClean' => true]);

        try {
            $this->articles->patchEntity($article, ['user' => ['username' => 'changed']], ['guard' => true]);
            $this->fail('Expected the invalid guard option to be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('Invalid `guard` option', $exception->getMessage());
        }

        $this->assertSame('original', $user->username);
        $this->assertFalse($user->isDirty());
    }

    public function testRejectedStrictPatchPreservesPatchability(): void
    {
        $this->articles->setEntityClass(PatchableArticle::class);
        $article = new PatchableArticle();
        $original = $article->getPatchable();

        try {
            $this->articles->patchEntity($article, ['author_id' => 2, 'body' => 'Allowed'], [
                'guard' => GuardMode::Strict,
                'patchableFields' => ['author_id' => true, '*' => false, 'body' => true],
            ]);
            $this->fail('Expected the guarded field to be rejected.');
        } catch (GuardedFieldException $exception) {
            $this->assertStringContainsString('author_id', $exception->getMessage());
        }

        $this->assertSame($original, $article->getPatchable());
        $this->articles->patchEntity($article, ['body' => 'Retry']);
        $this->assertFalse($article->has('body'));
    }

    public function testStrictPatchValidatesNewlyPatchableFields(): void
    {
        $article = new Entity(['body' => 'Original'], ['markClean' => true]);
        $article->setPatchable('body', false);
        $this->articles->getValidator()->add('body', 'minLength', [
            'rule' => ['minLength', 5],
            'on' => fn(array $context): bool => $context['entity']->isPatchable('body'),
        ]);

        $this->articles->patchEntity($article, ['body' => 'x'], [
            'guard' => GuardMode::Strict,
            'patchableFields' => ['body' => true],
        ]);

        $this->assertNotEmpty($article->getError('body'));
        $this->assertSame('Original', $article->get('body'));
        $this->assertSame('x', $article->getInvalidField('body'));
    }

    public function testStrictPatchChecksCustomPatchabilityBeforeMergingAssociations(): void
    {
        $user = new Entity(['username' => 'original'], ['markClean' => true]);
        $article = new class (['id' => 1, 'user' => $user], ['markNew' => false]) extends OpenArticleEntity {
            public function isPatchable(string $field): bool
            {
                if ($field === 'user' && !$this->isNew()) {
                    return false;
                }

                return parent::isPatchable($field);
            }
        };
        $original = $article->getPatchable();

        try {
            $this->articles->patchEntity($article, ['user' => ['username' => 'changed']], [
                'guard' => GuardMode::Strict,
                'patchableFields' => ['user' => true],
            ]);
            $this->fail('Expected the guarded association to be rejected.');
        } catch (GuardedFieldException $exception) {
            $this->assertStringContainsString('user', $exception->getMessage());
        }

        $this->assertSame('original', $user->username);
        $this->assertFalse($user->isDirty());
        $this->assertSame($original, $article->getPatchable());
    }

    public function testRejectedAssociationRestoresParentPatchability(): void
    {
        $user = new Entity(['username' => 'original']);
        $article = new Entity(['user' => $user]);
        $article->setPatchable('user', false);

        try {
            $this->articles->patchEntity($article, ['user' => ['username' => 'changed']], [
                'guard' => GuardMode::Strict,
                'patchableFields' => ['user' => true],
                'associated' => [
                    'Users' => ['guard' => GuardMode::Strict, 'patchableFields' => ['username' => false]],
                ],
            ]);
            $this->fail('Expected the guarded username to be rejected.');
        } catch (GuardedFieldException $exception) {
            $this->assertStringContainsString('username', $exception->getMessage());
        }

        $this->assertFalse($article->isPatchable('user'));
        $this->assertTrue($user->isPatchable('username'));
        $this->assertSame('original', $user->username);
    }

    public function testStrictPatchAppliesWildcardOverridesInOrder(): void
    {
        $article = new Entity();
        $this->articles->patchEntity($article, ['title' => 'Allowed'], [
            'guard' => GuardMode::Strict,
            'patchableFields' => ['body' => true, '*' => false, 'title' => true],
        ]);

        $this->assertSame('Allowed', $article->get('title'));
        $this->assertTrue($article->isPatchable('title'));
        $this->assertFalse($article->isPatchable('body'));
        $this->assertFalse($article->isPatchable('author_id'));
    }

    public function testStrictGuardRejectsParentFieldsBeforeMergingAssociations(): void
    {
        $user = new Entity(['username' => 'original'], ['markClean' => true]);
        $article = new Entity(['user' => $user], ['markClean' => true]);
        $article->setPatchable(['author_id', 'body'], false);

        try {
            $this->articles->patchEntity($article, [
                'user' => ['username' => 'changed'],
                'author_id' => 2,
                'body' => 'Guarded',
            ], ['guard' => GuardMode::Strict]);
            $this->fail('Expected the guarded fields to be reported.');
        } catch (GuardedFieldException $exception) {
            $this->assertStringContainsString('`author_id`, `body`', $exception->getMessage());
        }

        $this->assertSame('original', $user->username);
        $this->assertFalse($user->isDirty());
        $this->assertFalse($article->isDirty());
    }

    public function testStrictGuardRejectsPlainColumnsWithoutChangingEntity(): void
    {
        $article = new Entity(['title' => 'Original'], ['markClean' => true]);
        $article->setPatchable('author_id', false);
        try {
            $this->articles->patchEntity($article, ['title' => 'Changed', 'author_id' => 2], [
                'guard' => GuardMode::Strict,
                'associated' => [],
            ]);
            $this->fail('Expected the guarded field to be rejected.');
        } catch (GuardedFieldException $exception) {
            $this->assertStringContainsString('author_id', $exception->getMessage());
        }

        $this->assertSame('Original', $article->get('title'));
        $this->assertFalse($article->isDirty());
    }

    public function testMergeStrictGuardIgnoresFieldsRejectedByValidation(): void
    {
        $this->articles->getValidator()->integer('author_id');
        $article = new Entity();
        $article->setPatchable('author_id', false);

        $this->articles->patchEntity($article, ['title' => 'Updated', 'author_id' => 'invalid'], [
            'guard' => GuardMode::Strict,
        ]);

        $this->assertSame('Updated', $article->title);
        $this->assertNotEmpty($article->getError('author_id'));
        $this->assertSame('invalid', $article->getInvalidField('author_id'));
    }

    public function testStrictGuardRejectsLoadedAssociation(): void
    {
        $user = new Entity(['username' => 'original'], ['markClean' => true]);
        $article = new Entity(['user' => $user], ['markClean' => true]);
        $article->setPatchable('user', false);

        $this->expectException(GuardedFieldException::class);
        $this->expectExceptionMessage('Cannot patch guarded fields `user`');
        $this->articles->patchEntity($article, ['user' => ['username' => 'changed']], ['guard' => GuardMode::Strict]);
    }

    public function testDisabledGuardMergesGuardedAssociation(): void
    {
        $user = new Entity(['username' => 'original']);
        $article = new Entity(['user' => $user]);
        $article->setPatchable('user', false);

        $this->articles->patchEntity($article, ['user' => ['username' => 'changed']], ['guard' => GuardMode::Disabled]);

        $this->assertSame('changed', $user->username);
        $this->assertFalse($article->isPatchable('user'));
    }

    public function testPatchEntityWithDifferentGuardModesPerAssociation(): void
    {
        $article = new Entity([
            'user' => new Entity(['username' => 'original', 'password' => 'secret']),
            'comments' => [new Entity(['id' => 1, 'published' => 'N'])],
        ]);
        $data = [
            'user' => ['username' => 'updated', 'password' => 'changed'],
            'comments' => [['id' => 1, 'published' => 'Y']],
        ];

        $this->articles->patchEntity($article, $data, [
            'guard' => GuardMode::Strict,
            'associated' => [
                'Users' => ['guard' => GuardMode::Silent, 'patchableFields' => ['password' => false]],
                'Comments' => ['guard' => GuardMode::Disabled, 'patchableFields' => ['published' => false]],
            ],
        ]);

        $this->assertSame('updated', $article->user->username);
        $this->assertSame('secret', $article->user->password);
        $this->assertSame('Y', $article->comments[0]->published);
    }

    public function testMergeWithExplicitFieldsBypassesGuards(): void
    {
        $this->articles->setEntityClass(ProtectedArticle::class);
        $entity = $this->articles->newEmptyEntity();
        $this->articles->patchEntity($entity, ['id' => 1, 'author_id' => 2], [
            'fields' => ['author_id'],
            'guard' => GuardMode::Strict,
        ]);

        $this->assertNull($entity->get('id'));
        $this->assertSame(2, $entity->get('author_id'));
    }

    /**
     * Test merge() with belongsTo and patchableFields options
     */
    public function testMergePatchableFieldsBelongsTo(): void
    {
        $entity = new Entity([
            'id' => 1,
            'title' => 'Haz tags',
            'body' => 'Some content here',
            'user' => new Entity(['id' => 1, 'username' => 'original', 'password' => 'N']),
        ]);
        $data = [
            'title' => 'Updated',
            'user' => ['id' => 1, 'username' => 'updated', 'password' => 'replaced'],
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->merge(
            $entity,
            $data,
            ['associated' => ['Users' => ['patchableFields' => ['username' => true, 'password' => false]]]],
        );

        $this->assertSame($entity, $result);
        $this->assertSame('Updated', $result->title);
        $this->assertSame(1, $result->user->id);
        $this->assertSame('updated', $result->user->username);
        $this->assertSame('N', $result->user->password, 'should not be updated');
    }

    /**
     * Test merge() with hasMany and patchableFields options
     */
    public function testMergePatchableFieldsHasMany(): void
    {
        $entity = new Entity([
            'id' => 1,
            'title' => 'Haz tags',
            'body' => 'Some content here',
            'comments' => [
                new Entity(['id' => 1, 'comment' => 'hi', 'published' => 'N']),
            ],
        ]);
        $data = [
            'title' => 'Updated',
            'comments' => [
                ['id' => 1, 'comment' => 'updated', 'published' => 'Y'],
            ],
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->merge(
            $entity,
            $data,
            ['associated' => ['Comments' => ['patchableFields' => ['comment' => true, 'published' => false]]]],
        );

        $this->assertSame($entity, $result);
        $this->assertSame('Updated', $result->title);
        $this->assertSame(1, $result->comments[0]->id);
        $this->assertSame('updated', $result->comments[0]->comment);
        $this->assertSame('N', $result->comments[0]->published, 'should not be updated');
    }

    /**
     * Test merge() with belongsToMany and patchableFields options
     */
    public function testMergePatchableFieldsBelongsToMany(): void
    {
        $entity = new Entity([
            'id' => 1,
            'title' => 'Haz tags',
            'body' => 'Some content here',
            'tags' => [
                new Entity(['id' => 1, 'name' => 'Cake', 'description' => 'original']),
                new Entity(['id' => 2, 'name' => 'PHP', 'description' => 'original']),
            ],
        ]);
        $data = [
            'title' => 'Updated',
            'tags' => [
                ['id' => 1, 'name' => 'updated', 'description' => 'not allowed'],
            ],
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->merge(
            $entity,
            $data,
            ['associated' => ['Tags' => ['patchableFields' => ['name' => true, 'description' => false]]]],
        );

        $this->assertSame($entity, $result);
        $this->assertSame('Updated', $result->title);
        $this->assertSame(1, $result->tags[0]->id);
        $this->assertSame('updated', $result->tags[0]->name);
        $this->assertSame('original', $result->tags[0]->description, 'should not be updated');
    }

    /**
     * Provides empty values.
     */
    public static function emptyProvider(): array
    {
        return [
            [0],
            ['0'],
        ];
    }

    /**
     * Test merging empty values into an entity.
     */
    #[DataProvider('emptyProvider')]
    public function testMergeFalseyValues(int|string $value): void
    {
        $marshall = new Marshaller($this->articles);
        $entity = new Entity();
        $entity->setPatchable('*', true);
        $entity->clean();

        $entity = $marshall->merge($entity, ['author_id' => $value]);
        $this->assertTrue($entity->isDirty('author_id'), 'Field should be dirty');
        $this->assertSame(0, $entity->get('author_id'), 'Value should be zero');
    }

    /**
     * Test merge() doesn't dirty values that were null and are null again.
     */
    public function testMergeUnchangedNullValue(): void
    {
        $data = [
            'title' => 'My title',
            'author_id' => 1,
            'body' => null,
        ];
        $marshall = new Marshaller($this->articles);
        $entity = new Entity([
            'title' => 'Foo',
            'body' => null,
        ]);
        $entity->setPatchable('*', true);
        $entity->setNew(false);
        $entity->clean();
        $marshall->merge($entity, $data, []);

        $this->assertFalse($entity->isDirty('body'), 'unchanged null should not be dirty');
    }

    /**
     * Test merge() doesn't dirty objects which are equal.
     */
    public function testMergeWithSameObjectValue(): void
    {
        $created = new DateTime('2020-10-29');
        $entity = new Entity([
            'comment' => 'foo',
            'created' => $created,
        ]);
        $entity->setPatchable('*', true);
        $entity->setNew(false);
        $entity->clean();

        $data = [
            'comment' => 'bar',
            'created' => clone $created,
        ];
        $marshall = new Marshaller($this->comments);
        $marshall->merge($entity, $data);

        $this->assertFalse($entity->isDirty('created'));
    }

    /**
     * Tests that merge respects the entity patchable methods
     */
    public function testMergeWhitelist(): void
    {
        $data = [
            'title' => 'My title',
            'author_id' => 1,
            'not_in_schema' => true,
        ];
        $marshall = new Marshaller($this->articles);
        $entity = new Entity([
            'title' => 'Foo',
            'body' => 'My Content',
        ]);
        $entity->setPatchable('*', false);
        $entity->setPatchable('author_id', true);
        $entity->setNew(false);
        $entity->clean();

        $result = $marshall->merge($entity, $data, []);

        $expected = [
            'title' => 'Foo',
            'body' => 'My Content',
            'author_id' => 1,
        ];
        $this->assertEquals($expected, $result->toArray());
    }

    /**
     * Test merge() with an invalid association
     */
    public function testMergeInvalidAssociation(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot marshal data for `Derp` association. It is not associated with `Articles`.');
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'derp' => [
                'id' => 1,
                'username' => 'mark',
            ],
        ];
        $article = new Entity([
            'title' => 'title for post',
            'body' => 'body',
        ]);
        $marshall = new Marshaller($this->articles);
        $marshall->merge($article, $data, [
            'associated' => ['Derp'],
        ]);
    }

    /**
     * Test merge when fields contains an association.
     */
    public function testMergeWithSingleAssociationAndFields(): void
    {
        $user = new Entity([
            'username' => 'user',
        ]);
        $article = new Entity([
            'title' => 'title for post',
            'body' => 'body',
            'user' => $user,
        ]);

        $user->setPatchable('*', true);
        $article->setPatchable('*', true);

        $data = [
            'title' => 'Chelsea',
            'user' => [
                'username' => 'dee',
            ],
        ];

        $marshall = new Marshaller($this->articles);
        $marshall->merge($article, $data, [
            'fields' => ['title', 'user'],
            'associated' => ['Users' => []],
        ]);
        $this->assertSame($user, $article->user);
        $this->assertTrue($article->isDirty('user'));
    }

    /**
     * Tests that fields with the same value are not marked as dirty
     */
    public function testMergeDirty(): void
    {
        $marshall = new Marshaller($this->articles);
        $entity = new Entity([
            'title' => 'Foo',
            'author_id' => 1,
        ]);
        $data = [
            'title' => 'Foo',
            'author_id' => 1,
            'crazy' => true,
        ];
        $entity->setPatchable('*', true);
        $entity->clean();
        $result = $marshall->merge($entity, $data, []);

        $expected = [
            'title' => 'Foo',
            'author_id' => 1,
            'crazy' => true,
        ];
        $this->assertEquals($expected, $result->toArray());
        $this->assertFalse($entity->isDirty('title'));
        $this->assertFalse($entity->isDirty('author_id'));
        $this->assertTrue($entity->isDirty('crazy'));

        // https://github.com/cakephp/cakephp/issues/18346
        $entity = new class ([
            'title' => 'Foo',
            'author_id' => 1,
        ], ['useSetters' => false]) extends Entity {
            protected function _setTitle(string $name): string
            {
                return 'The ' . $name;
            }
        };
        $entity->clean();

        $this->assertSame('Foo', $entity->title);
        $marshall->merge($entity, ['title' => 'Foo', 'author_id' => 2]);
        $this->assertSame('Foo', $entity->title, 'Setter should not be called as the value is unchanged');
        $this->assertFalse($entity->isDirty('title'));
        $this->assertTrue($entity->isDirty('author_id'));
        $this->assertSame(2, $entity->author_id);
    }

    /**
     * Tests merging data into an associated entity
     */
    public function testMergeWithSingleAssociation(): void
    {
        $user = new Entity([
            'username' => 'mark',
            'password' => 'secret',
        ]);
        $entity = new Entity([
            'title' => 'My Title',
            'user' => $user,
        ]);
        $user->setPatchable('*', true);
        $entity->setPatchable('*', true);
        $entity->clean();

        $data = [
            'body' => 'My Content',
            'user' => [
                'password' => 'not a secret',
            ],
        ];
        $marshall = new Marshaller($this->articles);
        $marshall->merge($entity, $data, ['associated' => ['Users']]);

        $this->assertTrue($entity->isDirty('user'), 'association should be dirty');
        $this->assertTrue($entity->isDirty('body'), 'body should be dirty');
        $this->assertSame('My Content', $entity->body);
        $this->assertSame($user, $entity->user);
        $this->assertSame('mark', $entity->user->username);
        $this->assertSame('not a secret', $entity->user->password);
    }

    /**
     * Tests that new associated entities can be created when merging data into
     * a parent entity
     */
    public function testMergeCreateAssociation(): void
    {
        $entity = new Entity([
            'title' => 'My Title',
        ]);
        $entity->setPatchable('*', true);
        $entity->clean();

        $data = [
            'body' => 'My Content',
            'user' => [
                'username' => 'mark',
                'password' => 'not a secret',
            ],
        ];
        $marshall = new Marshaller($this->articles);
        $marshall->merge($entity, $data, ['associated' => ['Users']]);

        $this->assertSame('My Content', $entity->body);
        $this->assertInstanceOf(Entity::class, $entity->user);
        $this->assertSame('mark', $entity->user->username);
        $this->assertSame('not a secret', $entity->user->password);
        $this->assertTrue($entity->isDirty('user'));
        $this->assertTrue($entity->isDirty('body'));
        $this->assertTrue($entity->user->isNew());
    }

    /**
     * Test merge when an association has been replaced with null
     */
    public function testMergeAssociationNullOut(): void
    {
        $user = new Entity([
            'id' => 1,
            'username' => 'user',
        ]);
        $article = new Entity([
            'title' => 'title for post',
            'user_id' => 1,
            'user' => $user,
        ]);

        $user->setPatchable('*', true);
        $article->setPatchable('*', true);

        $data = [
            'title' => 'Chelsea',
            'user_id' => '',
            'user' => '',
        ];

        $marshall = new Marshaller($this->articles);
        $marshall->merge($article, $data, [
            'associated' => ['Users'],
        ]);
        $this->assertNull($article->user);
        $this->assertSame('', $article->user_id);
        $this->assertTrue($article->isDirty('user'));
    }

    /**
     * Tests merging one to many associations
     */
    public function testMergeMultipleAssociations(): void
    {
        $user = new Entity(['username' => 'mark', 'password' => 'secret']);
        $comment1 = new Entity(['id' => 1, 'comment' => 'A comment']);
        $comment2 = new Entity(['id' => 2, 'comment' => 'Another comment']);
        $entity = new Entity([
            'title' => 'My Title',
            'user' => $user,
            'comments' => [$comment1, $comment2],
        ]);

        $user->setPatchable('*', true);
        $comment1->setPatchable('*', true);
        $comment2->setPatchable('*', true);
        $entity->setPatchable('*', true);
        $entity->clean();

        $data = [
            'title' => 'Another title',
            'user' => ['password' => 'not so secret'],
            'comments' => [
                ['comment' => 'Extra comment 1'],
                ['id' => 2, 'comment' => 'Altered comment 2'],
                ['id' => 1, 'comment' => 'Altered comment 1'],
                ['id' => 3, 'comment' => 'Extra comment 3'],
                ['id' => 4, 'comment' => 'Extra comment 4'],
                ['comment' => 'Extra comment 2'],
            ],
        ];
        $marshall = new Marshaller($this->articles);

        $result = $marshall->merge($entity, $data, ['associated' => ['Users', 'Comments']]);
        $this->assertSame($entity, $result);
        $this->assertSame($user, $result->user);
        $this->assertTrue($result->isDirty('user'), 'association should be dirty');
        $this->assertSame('not so secret', $entity->user->password);

        $this->assertTrue($result->isDirty('comments'));
        $this->assertSame($comment1, $entity->comments[0]);
        $this->assertSame($comment2, $entity->comments[1]);
        $this->assertSame('Altered comment 1', $entity->comments[0]->comment);
        $this->assertSame('Altered comment 2', $entity->comments[1]->comment);

        $thirdComment = $this->articles->Comments
            ->find()
            ->where(['id' => 3])
            ->enableHydration(false)
            ->first();

        $this->assertEquals(
            ['comment' => 'Extra comment 3'] + $thirdComment,
            $entity->comments[2]->toArray(),
        );

        $forthComment = $this->articles->Comments
            ->find()
            ->where(['id' => 4])
            ->enableHydration(false)
            ->first();

        $this->assertEquals(
            ['comment' => 'Extra comment 4'] + $forthComment,
            $entity->comments[3]->toArray(),
        );

        $this->assertEquals(
            ['comment' => 'Extra comment 1'],
            $entity->comments[4]->toArray(),
        );
        $this->assertEquals(
            ['comment' => 'Extra comment 2'],
            $entity->comments[5]->toArray(),
        );
    }

    /**
     * Tests that merging data to a hasMany association with _ids works.
     */
    public function testMergeHasManyEntitiesFromIds(): void
    {
        $entity = $this->articles->get(1, ...['contain' => ['Comments']]);
        $this->assertNotEmpty($entity->comments);

        $marshall = new Marshaller($this->articles);
        $data = ['comments' => ['_ids' => [1, 2, 3]]];
        $result = $marshall->merge($entity, $data, ['associated' => ['Comments']]);

        $this->assertCount(3, $result->comments);
        $this->assertTrue($result->isDirty('comments'), 'Updated prop should be dirty');
        $this->assertInstanceOf(Entity::class, $result->comments[0]);
        $this->assertSame(1, $result->comments[0]->id);
        $this->assertInstanceOf(Entity::class, $result->comments[1]);
        $this->assertSame(2, $result->comments[1]->id);
        $this->assertInstanceOf(Entity::class, $result->comments[2]);
        $this->assertSame(3, $result->comments[2]->id);
    }

    /**
     * Tests that merging data to a hasMany association using onlyIds restricts operations.
     */
    public function testMergeHasManyEntitiesFromIdsOnlyIds(): void
    {
        $entity = $this->articles->get(1, ...['contain' => ['Comments']]);
        $this->assertNotEmpty($entity->comments);

        $marshall = new Marshaller($this->articles);
        $data = [
            'comments' => [
                '_ids' => [1],
                [
                    'comment' => 'Nope',
                ],
            ],
        ];
        $result = $marshall->merge($entity, $data, ['associated' => ['Comments' => ['onlyIds' => true]]]);

        $this->assertCount(1, $result->comments);
        $this->assertTrue($result->isDirty('comments'), 'Updated prop should be dirty');
        $this->assertInstanceOf(Entity::class, $result->comments[0]);
        $this->assertNotSame('Nope', $result->comments[0]->comment);
    }

    /**
     * Tests that merging data to an entity containing belongsToMany and _ids
     * will just overwrite the data
     */
    public function testMergeBelongsToManyEntitiesFromIds(): void
    {
        $entity = new Entity([
            'title' => 'Haz tags',
            'body' => 'Some content here',
            'tags' => [
                new Entity(['id' => 1, 'name' => 'Cake']),
                new Entity(['id' => 2, 'name' => 'PHP']),
            ],
        ]);

        $data = [
            'title' => 'Haz moar tags',
            'tags' => ['_ids' => [1, 2, 3]],
        ];
        $entity->setPatchable('*', true);
        $entity->clean();

        $marshall = new Marshaller($this->articles);
        $result = $marshall->merge($entity, $data, ['associated' => ['Tags']]);

        $this->assertCount(3, $result->tags);
        $this->assertTrue($result->isDirty('tags'), 'Updated prop should be dirty');
        $this->assertInstanceOf(Entity::class, $result->tags[0]);
        $this->assertInstanceOf(Entity::class, $result->tags[1]);
        $this->assertInstanceOf(Entity::class, $result->tags[2]);
    }

    /**
     * Tests that merging data to an entity containing belongsToMany and _ids
     * will not generate conflicting queries when associations are automatically selected
     */
    public function testMergeFromIdsWithAutoAssociation(): void
    {
        $entity = new Entity([
            'title' => 'Haz tags',
            'body' => 'Some content here',
            'tags' => [
                new Entity(['id' => 1, 'name' => 'Cake']),
                new Entity(['id' => 2, 'name' => 'PHP']),
            ],
        ]);

        $data = [
            'title' => 'Haz moar tags',
            'tags' => ['_ids' => [1, 2, 3]],
        ];
        $entity->setPatchable('*', true);
        $entity->clean();

        // Adding a forced join to have another table with the same column names
        $this->articles->Tags->getEventManager()->on('Model.beforeFind', function ($e, $query): void {
            $query->leftJoin(['a' => 'tags'], ['Tags.id' => identifier('a.id')]);
        });

        $marshall = new Marshaller($this->articles);
        $result = $marshall->merge($entity, $data, ['associated' => ['Tags']]);

        $this->assertCount(3, $result->tags);
        $this->assertTrue($result->isDirty('tags'));
    }

    /**
     * Tests that merging data to an entity containing belongsToMany and _ids
     * with additional association conditions works.
     */
    public function testMergeBelongsToManyFromIdsWithConditions(): void
    {
        $this->articles->associations()->get('Tags')->setConditions([
            'conditions' => ['ArticleTags.article_id' => 1],
        ]);

        $entity = new Entity([
            'title' => 'No tags',
            'body' => 'Some content here',
            'tags' => [],
        ]);

        $data = [
            'title' => 'Haz moar tags',
            'tags' => ['_ids' => [1, 2, 3]],
        ];
        $entity->setPatchable('*', true);
        $entity->clean();

        $marshall = new Marshaller($this->articles);
        $result = $marshall->merge($entity, $data, ['associated' => ['Tags']]);

        $this->assertCount(3, $result->tags);
        $this->assertTrue($result->isDirty('tags'));
        $this->assertInstanceOf(Entity::class, $result->tags[0]);
        $this->assertInstanceOf(Entity::class, $result->tags[1]);
        $this->assertInstanceOf(Entity::class, $result->tags[2]);
    }

    /**
     * Tests that merging data to an entity containing belongsToMany as an array
     * with additional association conditions works.
     */
    public function testMergeBelongsToManyFromArrayWithConditions(): void
    {
        $this->articles->associations()->get('Tags')->setConditions([
            'conditions' => ['ArticleTags.article_id' => 1],
        ]);

        $this->articles->Tags->getEventManager()
            ->on('Model.beforeFind', function (EventInterface $event, $query) use (&$called): void {
                $called = true;

                $query->where(['Tags.id' => greaterThanOrEquals(1)]);
            });

        $entity = new Entity([
            'title' => 'No tags',
            'body' => 'Some content here',
            'tags' => [],
        ]);

        $data = [
            'title' => 'Haz moar tags',
            'tags' => [
                ['id' => 1],
                ['id' => 2],
            ],
        ];
        $entity->setPatchable('*', true);
        $marshall = new Marshaller($this->articles);
        $result = $marshall->merge($entity, $data, ['associated' => ['Tags']]);

        $this->assertCount(2, $result->tags);
        $this->assertInstanceOf(Entity::class, $result->tags[0]);
        $this->assertInstanceOf(Entity::class, $result->tags[1]);
        $this->assertTrue($called);
    }

    /**
     * Tests that merging data to an entity containing belongsToMany and _ids
     * will ignore empty values.
     */
    public function testMergeBelongsToManyEntitiesFromIdsEmptyValue(): void
    {
        $entity = new Entity([
            'title' => 'Haz tags',
            'body' => 'Some content here',
            'tags' => [
                new Entity(['id' => 1, 'name' => 'Cake']),
                new Entity(['id' => 2, 'name' => 'PHP']),
            ],
        ]);

        $data = [
            'title' => 'Haz moar tags',
            'tags' => ['_ids' => ''],
        ];
        $entity->setPatchable('*', true);
        $marshall = new Marshaller($this->articles);
        $result = $marshall->merge($entity, $data, ['associated' => ['Tags']]);
        $this->assertCount(0, $result->tags);

        $data = [
            'title' => 'Haz moar tags',
            'tags' => ['_ids' => false],
        ];
        $result = $marshall->merge($entity, $data, ['associated' => ['Tags']]);
        $this->assertCount(0, $result->tags);

        $data = [
            'title' => 'Haz moar tags',
            'tags' => ['_ids' => null],
        ];
        $result = $marshall->merge($entity, $data, ['associated' => ['Tags']]);
        $this->assertCount(0, $result->tags);
        $this->assertTrue($result->isDirty('tags'));
    }

    /**
     * Test that the ids option restricts to only accepting ids for belongs to many associations.
     */
    public function testMergeBelongsToManyOnlyIdsRejectArray(): void
    {
        $entity = new Entity([
            'title' => 'Haz tags',
            'body' => 'Some content here',
            'tags' => [
                new Entity(['id' => 1, 'name' => 'Cake']),
                new Entity(['id' => 2, 'name' => 'PHP']),
            ],
        ]);

        $data = [
            'title' => 'Haz moar tags',
            'tags' => [
                ['name' => 'new'],
                ['name' => 'awesome'],
            ],
        ];
        $entity->setPatchable('*', true);
        $marshall = new Marshaller($this->articles);
        $result = $marshall->merge($entity, $data, [
            'associated' => ['Tags' => ['onlyIds' => true]],
        ]);
        $this->assertCount(0, $result->tags);
        $this->assertTrue($result->isDirty('tags'));
    }

    /**
     * Test that the ids option restricts to only accepting ids for belongs to many associations.
     */
    public function testMergeBelongsToManyOnlyIdsWithIds(): void
    {
        $entity = new Entity([
            'title' => 'Haz tags',
            'body' => 'Some content here',
            'tags' => [
                new Entity(['id' => 1, 'name' => 'Cake']),
                new Entity(['id' => 2, 'name' => 'PHP']),
            ],
        ]);

        $data = [
            'title' => 'Haz moar tags',
            'tags' => [
                '_ids' => [3],
            ],
        ];
        $entity->setPatchable('*', true);
        $marshall = new Marshaller($this->articles);
        $result = $marshall->merge($entity, $data, [
            'associated' => ['Tags' => ['ids' => true]],
        ]);
        $this->assertCount(1, $result->tags);
        $this->assertSame('tag3', $result->tags[0]->name);
        $this->assertTrue($result->isDirty('tags'));
    }

    /**
     * Test that invalid _joinData (scalar data) is not marshalled.
     */
    public function testMergeBelongsToManyJoinDataScalar(): void
    {
        $this->getTableLocator()->clear();
        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsToMany('Tags', [
            'through' => 'SpecialTags',
        ]);

        $entity = $articles->get(1, ...['contain' => 'Tags']);
        $data = [
            'title' => 'Haz data',
            'tags' => [
                ['id' => 3, 'tag' => 'Cake', '_joinData' => 'Invalid'],
            ],
        ];
        $marshall = new Marshaller($articles);
        $marshall->merge($entity, $data, ['associated' => 'Tags._joinData']);

        $articles->save($entity, ['associated' => ['Tags._joinData']]);
        $this->assertFalse($entity->tags[0]->isDirty('_joinData'));
        $this->assertEmpty($entity->tags[0]->_joinData);
    }

    /**
     * Test merging the _joinData entity for belongstomany associations when * is not
     * patchable.
     */
    public function testMergeBelongsToManyJoinDataNotPatchable(): void
    {
        $this->getTableLocator()->clear();
        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsToMany('Tags', [
            'through' => 'SpecialTags',
        ]);

        $entity = $articles->get(1, ...['contain' => 'Tags']);
        // Make only specific fields patchable, but not _joinData.
        $entity->tags[0]->setPatchable('*', false);
        $entity->tags[0]->setPatchable(['article_id', 'tag_id'], true);

        $data = [
            'title' => 'Haz data',
            'tags' => [
                ['id' => 3, 'tag' => 'Cake', '_joinData' => ['highlighted' => '1', 'author_id' => '99']],
            ],
        ];
        $marshall = new Marshaller($articles);
        $result = $marshall->merge($entity, $data, ['associated' => 'Tags._joinData']);

        $this->assertTrue($entity->isDirty('tags'), 'Association data changed');
        $this->assertTrue($entity->tags[0]->isDirty('_joinData'));
        $this->assertTrue($result->tags[0]->_joinData->isDirty('author_id'), 'Field not modified');
        $this->assertTrue($result->tags[0]->_joinData->isDirty('highlighted'), 'Field not modified');
        $this->assertSame(99, $result->tags[0]->_joinData->author_id);
        $this->assertTrue($result->tags[0]->_joinData->highlighted);
    }

    /**
     * Test that _joinData is marshalled consistently with both
     * new and existing records
     */
    public function testMergeBelongsToManyHandleJoinDataConsistently(): void
    {
        $this->getTableLocator()->clear();
        $articles = $this->getTableLocator()->get('Articles');
        $articles->belongsToMany('Tags', [
            'through' => 'SpecialTags',
        ]);

        $entity = $articles->get(1);
        $data = [
            'title' => 'Haz data',
            'tags' => [
                ['id' => 3, 'tag' => 'Cake', '_joinData' => ['highlighted' => true]],
            ],
        ];
        $marshall = new Marshaller($articles);
        $result = $marshall->merge($entity, $data, ['associated' => 'Tags']);

        $this->assertTrue($entity->isDirty('tags'));
        $this->assertInstanceOf(Entity::class, $result->tags[0]->_joinData);
        $this->assertTrue($result->tags[0]->_joinData->highlighted);

        // Also ensure merge() overwrites existing data.
        $entity = $articles->get(1, ...['contain' => 'Tags']);
        $data = [
            'title' => 'Haz data',
            'tags' => [
                ['id' => 3, 'tag' => 'Cake', '_joinData' => ['highlighted' => true]],
            ],
        ];
        $marshall = new Marshaller($articles);
        $result = $marshall->merge($entity, $data, ['associated' => 'Tags']);

        $this->assertTrue($entity->isDirty('tags'), 'association data changed');
        $this->assertInstanceOf(Entity::class, $result->tags[0]->_joinData);
        $this->assertTrue($result->tags[0]->_joinData->highlighted);
    }

    /**
     * Test merging belongsToMany data doesn't create 'new' entities.
     */
    public function testMergeBelongsToManyJoinDataAssociatedWithIds(): void
    {
        $data = [
            'title' => 'My title',
            'tags' => [
                [
                    'id' => 1,
                    '_joinData' => [
                        'active' => 1,
                        'user' => ['username' => 'MyLux'],
                    ],
                ],
                [
                    'id' => 2,
                    '_joinData' => [
                        'active' => 0,
                        'user' => ['username' => 'IronFall'],
                    ],
                ],
            ],
        ];
        $articlesTags = $this->getTableLocator()->get('ArticlesTags');
        $articlesTags->belongsTo('Users');

        $marshall = new Marshaller($this->articles);
        $article = $this->articles->get(1, ...['associated' => 'Tags']);
        $result = $marshall->merge($article, $data, ['associated' => ['Tags._joinData.Users']]);

        $this->assertTrue($result->isDirty('tags'));
        $this->assertInstanceOf(Entity::class, $result->tags[0]);
        $this->assertInstanceOf(Entity::class, $result->tags[1]);
        $this->assertInstanceOf(Entity::class, $result->tags[0]->_joinData->user);

        $this->assertInstanceOf(Entity::class, $result->tags[1]->_joinData->user);
        $this->assertFalse($result->tags[0]->isNew(), 'Should not be new, as id is in db.');
        $this->assertFalse($result->tags[1]->isNew(), 'Should not be new, as id is in db.');
        $this->assertSame(1, $result->tags[0]->id);
        $this->assertSame(2, $result->tags[1]->id);

        $this->assertSame(1, $result->tags[0]->_joinData->active);
        $this->assertSame(0, $result->tags[1]->_joinData->active);

        $this->assertSame(
            $data['tags'][0]['_joinData']['user']['username'],
            $result->tags[0]->_joinData->user->username,
        );
        $this->assertSame(
            $data['tags'][1]['_joinData']['user']['username'],
            $result->tags[1]->_joinData->user->username,
        );
    }

    /**
     * Same test as @see testMergeBelongsToManyJoinDataAssociatedWithIds
     * just without using dot notation in the marshalling process
     */
    public function testMergeBelongsToManyJoinDataAssociatedWithIdsWithoutDotNotation(): void
    {
        $data = [
            'title' => 'My title',
            'tags' => [
                [
                    'id' => 1,
                    '_joinData' => [
                        'active' => 1,
                        'user' => ['username' => 'MyLux'],
                    ],
                ],
                [
                    'id' => 2,
                    '_joinData' => [
                        'active' => 0,
                        'user' => ['username' => 'IronFall'],
                    ],
                ],
            ],
        ];
        $articlesTags = $this->getTableLocator()->get('ArticlesTags');
        $articlesTags->belongsTo('Users');

        $marshall = new Marshaller($this->articles);
        $article = $this->articles->get(1, ...['associated' => 'Tags']);
        $result = $marshall->merge($article, $data, ['associated' => [
            'Tags' => [
                'associated' => [
                    '_joinData' => [
                        'associated' => ['Users'],
                    ],
                ],
            ],
        ]]);

        $this->assertTrue($result->isDirty('tags'));
        $this->assertInstanceOf(Entity::class, $result->tags[0]);
        $this->assertInstanceOf(Entity::class, $result->tags[1]);
        $this->assertInstanceOf(Entity::class, $result->tags[0]->_joinData->user);

        $this->assertInstanceOf(Entity::class, $result->tags[1]->_joinData->user);
        $this->assertFalse($result->tags[0]->isNew(), 'Should not be new, as id is in db.');
        $this->assertFalse($result->tags[1]->isNew(), 'Should not be new, as id is in db.');
        $this->assertSame(1, $result->tags[0]->id);
        $this->assertSame(2, $result->tags[1]->id);

        $this->assertSame(1, $result->tags[0]->_joinData->active);
        $this->assertSame(0, $result->tags[1]->_joinData->active);

        $this->assertSame(
            $data['tags'][0]['_joinData']['user']['username'],
            $result->tags[0]->_joinData->user->username,
        );
        $this->assertSame(
            $data['tags'][1]['_joinData']['user']['username'],
            $result->tags[1]->_joinData->user->username,
        );

        $article = $this->articles->get(1, ...['associated' => 'Tags']);
        $result = $marshall->merge($article, $data, ['associated' => [
            'Tags' => [
                '_joinData' => ['Users'],
            ],
        ]]);

        $this->assertInstanceOf(Entity::class, $result->tags[0]->_joinData->user);
        $this->assertSame(
            $data['tags'][0]['_joinData']['user']['username'],
            $result->tags[0]->_joinData->user->username,
        );
    }

    /**
     * Test merging the _joinData entity for belongstomany associations.
     */
    public function testMergeBelongsToManyJoinData(): void
    {
        $initData = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'tags' => [
                [
                    'id' => 1,
                    'tag' => 'news',
                    '_joinData' => [
                        'active' => 0,
                    ],
                ],
                [
                    'id' => 2,
                    'tag' => 'cakephp',
                    '_joinData' => [
                        'active' => 0,
                    ],
                ],
            ],
        ];

        $options = ['associated' => ['Tags._joinData']];
        $marshall = new Marshaller($this->articles);
        $entity = $marshall->one($initData, $options);
        $entity->setPatchable('*', true);

        $data = [
            'title' => 'Haz data',
            'tags' => [
                ['id' => 1, 'tag' => 'Cake', '_joinData' => ['foo' => 'bar']],
                ['tag' => 'new tag', '_joinData' => ['active' => 1, 'foo' => 'baz']],
            ],
        ];
        $tag1 = $entity->tags[0];

        $result = $marshall->merge($entity, $data, $options);

        $this->assertSame($data['title'], $result->title);
        $this->assertSame('My content', $result->body);
        $this->assertTrue($result->isDirty('tags'));
        $this->assertSame($tag1, $entity->tags[0]);
        $this->assertSame($tag1->_joinData, $entity->tags[0]->_joinData);
        $this->assertSame(
            ['active' => 0, 'foo' => 'bar'],
            $entity->tags[0]->_joinData->toArray(),
        );
        $this->assertSame(
            ['active' => 1, 'foo' => 'baz'],
            $entity->tags[1]->_joinData->toArray(),
        );
        $this->assertSame('new tag', $entity->tags[1]->tag);
        $this->assertTrue($entity->tags[0]->isDirty('_joinData'));
        $this->assertTrue($entity->tags[1]->isDirty('_joinData'));

        // With custom junction property
        $this->articles->Tags->setJunctionProperty('_junction');
        $initData['tags'][0]['_junction'] = $initData['tags'][0]['_joinData'];
        $initData['tags'][1]['_junction'] = $initData['tags'][1]['_joinData'];
        unset($initData['tags'][0]['_joinData'], $initData['tags'][1]['_joinData']);

        $options = ['associated' => ['Tags._junction']];
        $marshall = new Marshaller($this->articles);
        $entity = $marshall->one($initData, $options);
        $entity->setPatchable('*', true);

        $data = [
            'title' => 'Haz data 2',
            'tags' => [
                ['id' => 1, 'tag' => 'Cake 2', '_junction' => ['foo' => 'bar 2']],
                ['tag' => 'new tag 2', '_junction' => ['active' => 1, 'foo' => 'baz 2']],
            ],
        ];
        $tag1 = $entity->tags[0];

        $result = $marshall->merge($entity, $data, $options);

        $this->assertSame($data['title'], $result->title);
        $this->assertSame('My content', $result->body);
        $this->assertTrue($result->isDirty('tags'));
        $this->assertSame($tag1, $entity->tags[0]);
        $this->assertSame($tag1->_junction, $entity->tags[0]->_junction);
        $this->assertSame(
            ['active' => 0, 'foo' => 'bar 2'],
            $entity->tags[0]->_junction->toArray(),
        );
        $this->assertSame(
            ['active' => 1, 'foo' => 'baz 2'],
            $entity->tags[1]->_junction->toArray(),
        );
        $this->assertSame('new tag 2', $entity->tags[1]->tag);
        $this->assertTrue($entity->tags[0]->isDirty('_junction'));
        $this->assertTrue($entity->tags[1]->isDirty('_junction'));
    }

    /**
     * Test merging associations inside _joinData
     */
    public function testMergeJoinDataAssociations(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'tags' => [
                [
                    'id' => 1,
                    'tag' => 'news',
                    '_joinData' => [
                        'active' => 0,
                        'user' => ['username' => 'Bill'],
                    ],
                ],
                [
                    'id' => 2,
                    'tag' => 'cakephp',
                    '_joinData' => [
                        'active' => 0,
                    ],
                ],
            ],
        ];

        $articlesTags = $this->getTableLocator()->get('ArticlesTags');
        $articlesTags->belongsTo('Users');

        $options = ['associated' => ['Tags._joinData.Users']];
        $marshall = new Marshaller($this->articles);
        $entity = $marshall->one($data, $options);
        $entity->setPatchable('*', true);

        $data = [
            'title' => 'Haz data',
            'tags' => [
                [
                    'id' => 1,
                    'tag' => 'news',
                    '_joinData' => [
                        'foo' => 'bar',
                        'user' => ['password' => 'secret'],
                    ],
                ],
                [
                    'id' => 2,
                    '_joinData' => [
                        'active' => 1,
                        'foo' => 'baz',
                        'user' => ['username' => 'ber'],
                    ],
                ],
            ],
        ];
        $tag1 = $entity->tags[0];
        $result = $marshall->merge($entity, $data, $options);

        $this->assertSame($data['title'], $result->title);
        $this->assertSame('My content', $result->body);
        $this->assertTrue($entity->isDirty('tags'));
        $this->assertSame($tag1, $entity->tags[0]);

        $this->assertTrue($tag1->isDirty('_joinData'));
        $this->assertSame($tag1->_joinData, $entity->tags[0]->_joinData);
        $this->assertSame('Bill', $entity->tags[0]->_joinData->user->username);
        $this->assertSame('secret', $entity->tags[0]->_joinData->user->password);
        $this->assertSame('ber', $entity->tags[1]->_joinData->user->username);
    }

    /**
     * Tests that merging belongsToMany association doesn't erase _joinData
     * on existing objects.
     */
    public function testMergeBelongsToManyIdsRetainJoinData(): void
    {
        $entity = $this->articles->get(1, ...['contain' => ['Tags']]);
        $entity->setPatchable('*', true);
        $original = $entity->tags[0]->_joinData;

        $this->assertInstanceOf(Entity::class, $entity->tags[0]->_joinData);

        $data = [
            'title' => 'Haz moar tags',
            'tags' => [
                ['id' => 1],
            ],
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->merge($entity, $data, ['associated' => ['Tags']]);

        $this->assertCount(1, $result->tags);
        $this->assertTrue($result->isDirty('tags'));
        $this->assertInstanceOf(Entity::class, $result->tags[0]);
        $this->assertInstanceOf(Entity::class, $result->tags[0]->_joinData);
        $this->assertSame($original, $result->tags[0]->_joinData, 'Should be same object');
    }

    /**
     * Test mergeMany() with a simple set of data.
     */
    public function testMergeManySimple(): void
    {
        $entities = [
            new OpenArticleEntity(['id' => 1, 'comment' => 'First post', 'user_id' => 2]),
            new OpenArticleEntity(['id' => 2, 'comment' => 'Second post', 'user_id' => 2]),
        ];
        $entities[0]->clean();
        $entities[1]->clean();

        $data = [
            ['id' => 2, 'comment' => 'Changed 2', 'user_id' => 2],
            ['id' => 1, 'comment' => 'Changed 1', 'user_id' => 1],
        ];
        $marshall = new Marshaller($this->comments);
        $result = $marshall->mergeMany($entities, $data);

        $this->assertSame($entities[0], $result[0]);
        $this->assertSame($entities[1], $result[1]);
        $this->assertSame('Changed 1', $result[0]->comment);
        $this->assertSame(1, $result[0]->user_id);
        $this->assertSame('Changed 2', $result[1]->comment);
        $this->assertTrue($result[0]->isDirty('user_id'));
        $this->assertFalse($result[1]->isDirty('user_id'));
    }

    /**
     * Test mergeMany() with some invalid data
     */
    public function testMergeManyInvalidData(): void
    {
        $entities = [
            new OpenArticleEntity(['id' => 1, 'comment' => 'First post', 'user_id' => 2]),
            new OpenArticleEntity(['id' => 2, 'comment' => 'Second post', 'user_id' => 2]),
        ];
        $entities[0]->clean();
        $entities[1]->clean();

        $data = [
            ['id' => 2, 'comment' => 'Changed 2', 'user_id' => 2],
            ['id' => 1, 'comment' => 'Changed 1', 'user_id' => 1],
            '_csrfToken' => 'abc123',
        ];
        $marshall = new Marshaller($this->comments);
        $result = $marshall->mergeMany($entities, $data);

        $this->assertSame($entities[0], $result[0]);
        $this->assertSame($entities[1], $result[1]);
    }

    /**
     * Tests that only records found in the data array are returned, those that cannot
     * be matched are discarded
     */
    public function testMergeManyWithAppend(): void
    {
        $entities = [
            new OpenArticleEntity(['comment' => 'First post', 'user_id' => 2]),
            new OpenArticleEntity(['id' => 2, 'comment' => 'Second post', 'user_id' => 2]),
        ];
        $entities[0]->clean();
        $entities[1]->clean();

        $data = [
            ['id' => 2, 'comment' => 'Changed 2', 'user_id' => 2],
            ['id' => 1, 'comment' => 'Comment 1', 'user_id' => 1],
        ];
        $marshall = new Marshaller($this->comments);
        $result = $marshall->mergeMany($entities, $data);

        $this->assertCount(2, $result);
        $this->assertNotSame($entities[0], $result[0]);
        $this->assertSame($entities[1], $result[0]);
        $this->assertSame('Changed 2', $result[0]->comment);

        $this->assertSame('Comment 1', $result[1]->comment);
    }

    /**
     * Test that mergeMany() handles composite key associations properly.
     *
     * The articles_tags table has a composite primary key, and should be
     * handled correctly.
     */
    public function testMergeManyCompositeKey(): void
    {
        $articlesTags = $this->getTableLocator()->get('ArticlesTags');

        $entities = [
            new OpenArticleEntity(['article_id' => 1, 'tag_id' => 2]),
            new OpenArticleEntity(['article_id' => 1, 'tag_id' => 1]),
        ];
        $entities[0]->clean();
        $entities[1]->clean();

        $data = [
            ['article_id' => 1, 'tag_id' => 1],
            ['article_id' => 1, 'tag_id' => 2],
        ];
        $marshall = new Marshaller($articlesTags);
        $result = $marshall->mergeMany($entities, $data);

        $this->assertCount(2, $result, 'Should have two records');
        $this->assertSame($entities[0], $result[0], 'Should retain object');
        $this->assertSame($entities[1], $result[1], 'Should retain object');
    }

    /**
     * Test that mergeMany() keeps all new records when they have no complete composite key.
     */
    public function testMergeManyCompositeKeyNewRecords(): void
    {
        $siteArticles = $this->getTableLocator()->get('SiteArticles', [
            'entityClass' => OpenArticleEntity::class,
        ]);
        $entity = new OpenArticleEntity(['id' => 1, 'site_id' => 1, 'title' => 'Existing'], ['markClean' => true]);

        $data = [
            ['id' => 1, 'site_id' => 1, 'title' => 'Changed'],
            ['site_id' => 1, 'title' => 'New 1'],
            ['site_id' => 1, 'title' => 'New 2'],
            ['title' => 'New 3'],
            ['id' => '', 'title' => 'New 4'],
        ];
        $marshall = new Marshaller($siteArticles);
        $result = $marshall->mergeMany([$entity], $data, ['validate' => false]);

        $this->assertSame(
            ['Changed', 'New 1', 'New 2', 'New 3', 'New 4'],
            array_column($result, 'title'),
        );
        $this->assertSame($entity, $result[0], 'Should retain object');
    }

    /**
     * Test that mergeMany() finds an entity with an empty string in its composite key.
     */
    public function testMergeManyCompositeKeyWithEmptyString(): void
    {
        $table = $this->getTableLocator()->get('SiteTags', [
            'table' => 'site_tags',
            'entityClass' => OpenArticleEntity::class,
        ]);
        $table->setSchema([
            'site_id' => 'integer',
            'name' => 'string',
            'title' => 'string',
            '_constraints' => ['primary' => ['type' => 'primary', 'columns' => ['site_id', 'name']]],
        ]);
        $marshall = new Marshaller($table);
        $records = [
            ['site_id' => 1, 'name' => '', 'title' => 'Changed'],
            ['site_id' => 1, 'title' => 'New'],
        ];
        foreach ([$records, array_reverse($records)] as $data) {
            $entity = new OpenArticleEntity(
                ['site_id' => 1, 'name' => '', 'body' => 'Loaded'],
                ['markClean' => true, 'markNew' => false],
            );
            $result = $marshall->mergeMany([$entity], $data, ['validate' => false]);

            $this->assertCount(2, $result);
            $this->assertSame($entity, $result[0], 'Should retain object');
            $this->assertSame('Changed', $entity->title);
            $this->assertSame('Loaded', $entity->body);
            $this->assertTrue($result[1]->isNew());
            $this->assertSame('New', $result[1]->title);
        }

        // An entity that isn't saved yet has no name either.
        $entity = new OpenArticleEntity(['site_id' => 1, 'body' => 'Not saved']);
        $result = $marshall->mergeMany([$entity], $records, ['validate' => false]);
        $this->assertSame($entity, $result[0], 'Should retain object');
        $this->assertSame(['New', 'Changed'], array_column($result, 'title'));
    }

    /**
     * Test mergeMany() with forced contain to ensure aliases are used in queries.
     */
    public function testMergeManyExistingQueryAliases(): void
    {
        $entities = [
            new OpenArticleEntity(['id' => 1, 'comment' => 'First post', 'user_id' => 2], ['markClean' => true]),
        ];

        $data = [
            ['id' => 1, 'comment' => 'Changed 1', 'user_id' => 1],
            ['id' => 2, 'comment' => 'Changed 2', 'user_id' => 2],
        ];
        $this->comments->getEventManager()->on('Model.beforeFind', function (EventInterface $event, $query): void {
            $query->contain(['Articles']);
        });
        $marshall = new Marshaller($this->comments);
        $result = $marshall->mergeMany($entities, $data);

        $this->assertSame($entities[0], $result[0]);
    }

    /**
     * Test mergeMany() when the exist check returns nothing.
     */
    public function testMergeManyExistQueryFails(): void
    {
        $entities = [
            new Entity(['id' => 1, 'comment' => 'First post', 'user_id' => 2]),
            new Entity(['id' => 2, 'comment' => 'Second post', 'user_id' => 2]),
        ];
        $entities[0]->clean();
        $entities[1]->clean();

        $data = [
            ['id' => 2, 'comment' => 'Changed 2', 'user_id' => 2],
            ['id' => 1, 'comment' => 'Changed 1', 'user_id' => 1],
            ['id' => 3, 'comment' => 'New 1'],
        ];
        $comments = $this->getTableLocator()->get('GreedyComments', [
            'className' => GreedyCommentsTable::class,
        ]);
        $marshall = new Marshaller($comments);
        $result = $marshall->mergeMany($entities, $data);

        $this->assertCount(3, $result);
        $this->assertSame('Changed 1', $result[0]->comment);
        $this->assertSame(1, $result[0]->user_id);
        $this->assertSame('Changed 2', $result[1]->comment);
        $this->assertSame('New 1', $result[2]->comment);
    }

    /**
     * Tests merge with data types that need to be marshalled
     */
    public function testMergeComplexType(): void
    {
        $entity = new Entity(
            ['comment' => 'My Comment text'],
            ['markNew' => false, 'markClean' => true],
        );
        $data = [
            'created' => [
                'year' => '2014',
                'month' => '2',
                'day' => 14,
            ],
        ];
        $marshall = new Marshaller($this->comments);
        $marshall->merge($entity, $data);
        $this->assertInstanceOf(DateTime::class, $entity->created);
        $this->assertSame('2014-02-14', $entity->created->format('Y-m-d'));
    }

    /**
     * Tests that it is possible to pass a fields option to the marshaller
     */
    public function testOneWithFields(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => null,
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, ['fields' => ['title', 'author_id']]);

        $this->assertInstanceOf(Entity::class, $result);
        unset($data['body']);
        $this->assertEquals($data, $result->toArray());
    }

    /**
     * Test one() with strictFields option
     */
    public function testOneWithStrictFields(): void
    {
        // Add validation rules
        $this->articles->getValidator()
            ->requirePresence('title')
            ->notEmptyString('title');

        $data = [
            'title' => '',
            'body' => 'My content',
            'author_id' => 'invalid',
        ];
        $marshall = new Marshaller($this->articles);

        // Without strictFields, all fields are validated
        $result = $marshall->one($data, ['fields' => ['body']]);
        $this->assertInstanceOf(Entity::class, $result);
        $this->assertEquals(['body' => 'My content'], $result->toArray());
        // We have validation errors for title even though it wasn't in fields
        $this->assertNotEmpty($result->getErrors());

        // With strictFields, only the specified fields are validated
        $result = $marshall->one($data, ['fields' => ['body'], 'strictFields' => true]);
        $this->assertInstanceOf(Entity::class, $result);
        $this->assertEquals(['body' => 'My content'], $result->toArray());
        // No validation errors as we only validate the fields list
        $this->assertEmpty($result->getErrors());
    }

    /**
     * Test one() with translations
     */
    public function testOneWithTranslations(): void
    {
        $this->articles->addBehavior('Translate', [
            'fields' => ['title', 'body'],
        ]);

        $data = [
            'author_id' => 1,
            '_translations' => [
                'en' => [
                    'title' => 'English Title',
                    'body' => 'English Content',
                ],
                'es' => [
                    'title' => 'Titulo Español',
                    'body' => 'Contenido Español',
                ],
            ],
            'user' => [
                'id' => 1,
                'username' => 'mark',
            ],
        ];

        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, ['associated' => ['Users']]);
        $this->assertEmpty($result->getErrors());
        $this->assertSame(1, $result->author_id);
        $this->assertInstanceOf(OpenArticleEntity::class, $result->user);
        $this->assertSame('mark', $result->user->username);

        $translations = $result->get('_translations');
        $this->assertCount(2, $translations);
        $this->assertInstanceOf(OpenArticleEntity::class, $translations['en']);
        $this->assertInstanceOf(OpenArticleEntity::class, $translations['es']);
        $this->assertEquals($data['_translations']['en'], $translations['en']->toArray());
    }

    /**
     * Tests that it is possible to pass a fields option to the merge method
     */
    public function testMergeWithFields(): void
    {
        $data = [
            'title' => 'My title',
            'body' => null,
            'author_id' => 1,
        ];
        $marshall = new Marshaller($this->articles);
        $entity = new Entity([
            'title' => 'Foo',
            'body' => 'My content',
            'author_id' => 2,
        ]);
        $entity->setPatchable('*', false);
        $entity->setNew(false);
        $entity->clean();
        $result = $marshall->merge($entity, $data, ['fields' => ['title', 'body']]);

        $expected = [
            'title' => 'My title',
            'body' => null,
            'author_id' => 2,
        ];

        $this->assertSame($entity, $result);
        $this->assertEquals($expected, $result->toArray());
        $this->assertFalse($entity->isPatchable('*'));
    }

    /**
     * Tests that it is possible to pass a strict fields option to the merge method
     */
    public function testMergeWithFieldsStrict(): void
    {
        $this->articles->getValidator()
            ->requirePresence('title')
            ->notEmptyString('title');

        $data = [
            'title' => null,
            'body' => 'My body',
            'author_id' => 1,
        ];
        $marshall = new Marshaller($this->articles);

        $entity = new Entity([
            'title' => 'Foo',
            'body' => 'My content',
            'author_id' => 2,
        ]);

        $entity->setPatchable('*', false);
        $entity->setNew(false);
        $entity->clean();
        $result = $marshall->merge($entity, $data, ['fields' => ['body']]);

        $expected = [
            'title' => 'Foo',
            'body' => 'My body',
            'author_id' => 2,
        ];

        $this->assertSame($entity, $result);
        $this->assertEquals($expected, $result->toArray());
        $this->assertFalse($entity->isPatchable('*'));
        // We have validation errors though
        $this->assertNotEmpty($entity->getErrors());

        $entity = new Entity([
            'title' => 'Foo',
            'body' => 'My content',
            'author_id' => 2,
        ]);

        $entity->setPatchable('*', false);
        $entity->setNew(false);
        $entity->clean();
        $result = $marshall->merge($entity, $data, ['fields' => ['body'], 'strictFields' => true]);

        $this->assertSame($entity, $result);
        $this->assertEquals($expected, $result->toArray());
        $this->assertFalse($entity->isPatchable('*'));
        // We only validate fields list now
        $this->assertEmpty($entity->getErrors());
    }

    /**
     * Test that many() also receives a fields option
     */
    public function testManyFields(): void
    {
        $data = [
            ['comment' => 'First post', 'user_id' => 2, 'foo' => 'bar'],
            ['comment' => 'Second post', 'user_id' => 2, 'foo' => 'bar'],
        ];
        $marshall = new Marshaller($this->comments);
        $result = $marshall->many($data, ['fields' => ['comment', 'user_id']]);

        $this->assertCount(2, $result);
        unset($data[0]['foo'], $data[1]['foo']);
        $this->assertEquals($data[0], $result[0]->toArray());
        $this->assertEquals($data[1], $result[1]->toArray());
    }

    /**
     * Test that many() also receives a fields option
     */
    public function testMergeManyFields(): void
    {
        $entities = [
            new OpenArticleEntity(['id' => 1, 'comment' => 'First post', 'user_id' => 2]),
            new OpenArticleEntity(['id' => 2, 'comment' => 'Second post', 'user_id' => 2]),
        ];
        $entities[0]->clean();
        $entities[1]->clean();

        $data = [
            ['id' => 2, 'comment' => 'Changed 2', 'user_id' => 10],
            ['id' => 1, 'comment' => 'Changed 1', 'user_id' => 20],
        ];
        $marshall = new Marshaller($this->comments);
        $result = $marshall->mergeMany($entities, $data, ['fields' => ['id', 'comment']]);

        $this->assertSame($entities[0], $result[0]);
        $this->assertSame($entities[1], $result[1]);

        $expected = ['id' => 2, 'comment' => 'Changed 2', 'user_id' => 2];
        $this->assertEquals($expected, $entities[1]->toArray());

        $expected = ['id' => 1, 'comment' => 'Changed 1', 'user_id' => 2];
        $this->assertEquals($expected, $entities[0]->toArray());
    }

    /**
     * test marshalling association data while passing a fields
     */
    public function testAssociationsFields(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'user' => [
                'username' => 'mark',
                'password' => 'secret',
                'foo' => 'bar',
            ],
        ];
        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, [
            'fields' => ['title', 'body', 'user'],
            'associated' => [
                'Users' => ['fields' => ['username', 'foo']],
            ],
        ]);

        $this->assertSame($data['title'], $result->title);
        $this->assertSame($data['body'], $result->body);
        $this->assertNull($result->author_id);

        $this->assertInstanceOf(Entity::class, $result->user);
        $this->assertSame($data['user']['username'], $result->user->username);
        $this->assertNull($result->user->password);
    }

    /**
     * Tests merging associated data with a fields
     */
    public function testMergeAssociationWithfields(): void
    {
        $user = new Entity([
            'username' => 'mark',
            'password' => 'secret',
        ]);
        $entity = new Entity([
            'tile' => 'My Title',
            'user' => $user,
        ]);
        $user->setPatchable('*', true);
        $entity->setPatchable('*', true);

        $data = [
            'body' => 'My Content',
            'something' => 'else',
            'user' => [
                'password' => 'not a secret',
                'extra' => 'data',
            ],
        ];
        $marshall = new Marshaller($this->articles);
        $marshall->merge($entity, $data, [
            'fields' => ['something'],
            'associated' => ['Users' => ['fields' => ['extra']]],
        ]);
        $this->assertNull($entity->body);
        $this->assertSame('else', $entity->something);
        $this->assertSame($user, $entity->user);
        $this->assertSame('mark', $entity->user->username);
        $this->assertSame('secret', $entity->user->password);
        $this->assertSame('data', $entity->user->extra);
        $this->assertTrue($entity->isDirty('user'));
    }

    /**
     * Test marshalling nested associations on the _joinData structure
     * while having a fields
     */
    public function testJoinDataWhiteList(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'tags' => [
                [
                    'tag' => 'news',
                    '_joinData' => [
                        'active' => 1,
                        'crazy' => 'data',
                        'user' => ['username' => 'Bill'],
                    ],
                ],
                [
                    'tag' => 'cakephp',
                    '_joinData' => [
                        'active' => 0,
                        'crazy' => 'stuff',
                        'user' => ['username' => 'Mark'],
                    ],
                ],
            ],
        ];

        $articlesTags = $this->getTableLocator()->get('ArticlesTags');
        $articlesTags->belongsTo('Users');

        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, [
            'associated' => [
                'Tags._joinData' => ['fields' => ['active', 'user']],
                'Tags._joinData.Users',
            ],
        ]);
        $this->assertInstanceOf(
            Entity::class,
            $result->tags[0]->_joinData->user,
            'joinData should contain a user entity.',
        );
        $this->assertSame('Bill', $result->tags[0]->_joinData->user->username);
        $this->assertInstanceOf(
            Entity::class,
            $result->tags[1]->_joinData->user,
            'joinData should contain a user entity.',
        );
        $this->assertSame('Mark', $result->tags[1]->_joinData->user->username);

        $this->assertNull($result->tags[0]->_joinData->crazy);
        $this->assertNull($result->tags[1]->_joinData->crazy);
    }

    /**
     * Test merging the _joinData entity for belongstomany associations
     * while passing a whitelist
     */
    public function testMergeJoinDataWithFields(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'tags' => [
                [
                    'id' => 1,
                    'tag' => 'news',
                    '_joinData' => [
                        'active' => 0,
                    ],
                ],
                [
                    'id' => 2,
                    'tag' => 'cakephp',
                    '_joinData' => [
                        'active' => 0,
                    ],
                ],
            ],
        ];

        $options = ['associated' => ['Tags' => ['associated' => ['_joinData']]]];
        $marshall = new Marshaller($this->articles);
        $entity = $marshall->one($data, $options);
        $entity->setPatchable('*', true);

        $data = [
            'title' => 'Haz data',
            'tags' => [
                ['id' => 1, 'tag' => 'Cake', '_joinData' => ['foo' => 'bar', 'crazy' => 'something']],
                ['tag' => 'new tag', '_joinData' => ['active' => 1, 'foo' => 'baz']],
            ],
        ];

        $tag1 = $entity->tags[0];
        $result = $marshall->merge($entity, $data, [
            'associated' => ['Tags._joinData' => ['fields' => ['foo']]],
        ]);
        $this->assertSame($data['title'], $result->title);
        $this->assertSame('My content', $result->body);
        $this->assertSame($tag1, $entity->tags[0]);
        $this->assertSame($tag1->_joinData, $entity->tags[0]->_joinData);
        $this->assertSame(
            ['active' => 0, 'foo' => 'bar'],
            $entity->tags[0]->_joinData->toArray(),
        );
        $this->assertSame(
            ['foo' => 'baz'],
            $entity->tags[1]->_joinData->toArray(),
        );
        $this->assertSame('new tag', $entity->tags[1]->tag);
        $this->assertTrue($entity->tags[0]->isDirty('_joinData'));
        $this->assertTrue($entity->tags[1]->isDirty('_joinData'));
    }

    /**
     * Tests marshalling with validation errors
     */
    public function testValidationFail(): void
    {
        $data = [
            'title' => 'Thing',
            'body' => 'hey',
        ];

        $this->articles->getValidator()->requirePresence('thing');
        $marshall = new Marshaller($this->articles);
        $entity = $marshall->one($data);
        $this->assertNotEmpty($entity->getError('thing'));
    }

    /**
     * Tests that associations are validated and custom validators can be used
     */
    public function testValidateWithAssociationsAndCustomValidator(): void
    {
        $data = [
            'title' => 'foo',
            'body' => 'bar',
            'user' => [
                'name' => 'Susan',
            ],
            'comments' => [
                [
                    'comment' => 'foo',
                ],
            ],
        ];
        $validator = new Validator()->add('body', 'numeric', ['rule' => 'numeric']);
        $this->articles->setValidator('custom', $validator);

        $validator2 = new Validator()->requirePresence('thing');
        $this->articles->Users->setValidator('customThing', $validator2);

        $this->articles->Comments->setValidator('default', $validator2);

        $entity = new Marshaller($this->articles)->one($data, [
            'validate' => 'custom',
            'associated' => ['Users', 'Comments'],
        ]);
        $this->assertNotEmpty($entity->getError('body'), 'custom was not used');
        $this->assertNull($entity->body);
        $this->assertEmpty($entity->user->getError('thing'));
        $this->assertNotEmpty($entity->comments[0]->getError('thing'));

        $entity = new Marshaller($this->articles)->one($data, [
            'validate' => 'custom',
            'associated' => ['Users' => ['validate' => 'customThing'], 'Comments'],
        ]);
        $this->assertNotEmpty($entity->getError('body'));
        $this->assertNull($entity->body);
        $this->assertNotEmpty($entity->user->getError('thing'), 'customThing was not used');
        $this->assertNotEmpty($entity->comments[0]->getError('thing'));
    }

    /**
     * Tests that validation can be bypassed
     */
    public function testSkipValidation(): void
    {
        $data = [
            'title' => 'foo',
            'body' => 'bar',
            'user' => [
                'name' => 'Susan',
            ],
        ];
        $validator = new Validator()->requirePresence('thing');
        $this->articles->setValidator('default', $validator);
        $this->articles->Users->setValidator('default', $validator);

        $entity = new Marshaller($this->articles)->one($data, [
            'validate' => false,
            'associated' => ['Users'],
        ]);
        $this->assertEmpty($entity->getError('thing'));
        $this->assertNotEmpty($entity->user->getError('thing'));

        $entity = new Marshaller($this->articles)->one($data, [
            'associated' => ['Users' => ['validate' => false]],
        ]);
        $this->assertNotEmpty($entity->getError('thing'));
        $this->assertEmpty($entity->user->getError('thing'));
    }

    /**
     * Tests that invalid property is being filled when data cannot be patched into an entity.
     */
    public function testValidationWithInvalidFilled(): void
    {
        $data = [
            'title' => 'foo',
            'number' => 'bar',
        ];
        $this->articles->setValidator(
            'custom',
            new Validator()->add('number', 'numeric', ['rule' => 'numeric']),
        );
        $marshall = new Marshaller($this->articles);
        $entity = $marshall->one($data, ['validate' => 'custom']);
        $this->assertNotEmpty($entity->getError('number'));
        $this->assertNull($entity->number);
        $this->assertSame(['number' => 'bar'], $entity->getInvalid());
    }

    /**
     * Test merge with validation error
     */
    public function testMergeWithValidation(): void
    {
        $data = [
            'title' => 'My title',
            'author_id' => 'foo',
        ];
        $marshall = new Marshaller($this->articles);
        $entity = new Entity([
            'id' => 1,
            'title' => 'Foo',
            'body' => 'My Content',
            'author_id' => 1,
        ]);
        $this->assertEmpty($entity->getInvalid());

        $entity->setPatchable('*', true);
        $entity->setNew(false);
        $entity->clean();

        $this->articles->getValidator()
            ->requirePresence('thing', 'update')
            ->requirePresence('id', 'update')
            ->add('author_id', 'numeric', ['rule' => 'numeric'])
            ->add('id', 'numeric', ['rule' => 'numeric', 'on' => 'update']);

        $expected = clone $entity;
        $result = $marshall->merge($expected, $data, []);

        $this->assertSame($expected, $result);
        $this->assertSame(1, $result->author_id);
        $this->assertNotEmpty($result->getError('thing'));
        $this->assertEmpty($result->getError('id'));

        $this->articles->getValidator()->requirePresence('thing', 'create');
        $result = $marshall->merge($entity, $data, []);

        $this->assertEmpty($result->getError('thing'));
        $this->assertSame(['author_id' => 'foo'], $result->getInvalid());
    }

    /**
     * Test merge with validation and create or update validation rules
     */
    public function testMergeWithCreate(): void
    {
        $data = [
            'title' => 'My title',
            'author_id' => 'foo',
        ];
        $marshall = new Marshaller($this->articles);
        $entity = new Entity([
            'title' => 'Foo',
            'body' => 'My Content',
            'author_id' => 1,
        ]);
        $entity->setPatchable('*', true);
        $entity->setNew(true);
        $entity->clean();

        $this->articles->getValidator()
            ->requirePresence('thing', 'update')
            ->add('author_id', 'numeric', ['rule' => 'numeric', 'on' => 'update']);

        $expected = clone $entity;
        $result = $marshall->merge($expected, $data, []);

        $this->assertEmpty($result->getError('author_id'));
        $this->assertEmpty($result->getError('thing'));

        $entity->clean();
        $entity->setNew(false);
        $result = $marshall->merge($entity, $data, []);
        $this->assertNotEmpty($result->getError('author_id'));
        $this->assertNotEmpty($result->getError('thing'));
    }

    /**
     * Test merge() with translate behavior integration
     */
    public function testMergeWithTranslations(): void
    {
        $this->articles->addBehavior('Translate', [
            'fields' => ['title', 'body'],
        ]);

        $data = [
            'author_id' => 1,
            '_translations' => [
                'en' => [
                    'title' => 'English Title',
                    'body' => 'English Content',
                ],
                'es' => [
                    'title' => 'Titulo Español',
                    'body' => 'Contenido Español',
                ],
            ],
        ];

        $marshall = new Marshaller($this->articles);
        $entity = $this->articles->newEmptyEntity();
        $result = $marshall->merge($entity, $data, []);

        $this->assertSame($entity, $result);
        $this->assertEmpty($result->getErrors());
        $this->assertTrue($result->isDirty('_translations'));

        $translations = $result->get('_translations');
        $this->assertCount(2, $translations);
        $this->assertInstanceOf(OpenArticleEntity::class, $translations['en']);
        $this->assertInstanceOf(OpenArticleEntity::class, $translations['es']);

        /** @var \Cake\Datasource\EntityInterface $translation */
        $translation = $translations['en'];
        $this->assertEquals($data['_translations']['en'], $translation->toArray());
    }

    /**
     * Test Model.beforeMarshal event.
     */
    public function testBeforeMarshalEvent(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'user' => [
                'name' => 'Robert',
                'username' => 'rob',
            ],
        ];

        $marshall = new Marshaller($this->articles);

        $this->articles->getEventManager()->on(
            'Model.beforeMarshal',
            function ($e, $data, $options): void {
                $this->assertArrayHasKey('validate', $options);
                $data['title'] = 'Modified title';
                $data['user']['username'] = 'robert';

                $options['associated'] = ['Users'];
            },
        );

        $entity = $marshall->one($data);

        $this->assertSame('Modified title', $entity->title);
        $this->assertSame('My content', $entity->body);
        $this->assertSame('Robert', $entity->user->name);
        $this->assertSame('robert', $entity->user->username);
    }

    /**
     * Test Model.beforeMarshal event on associated tables.
     */
    public function testBeforeMarshalEventOnAssociations(): void
    {
        $data = [
            'title' => 'My title',
            'body' => 'My content',
            'author_id' => 1,
            'user' => [
                'username' => 'mark',
                'password' => 'secret',
            ],
            'comments' => [
                ['comment' => 'First post', 'user_id' => 2],
                ['comment' => 'Second post', 'user_id' => 2],
            ],
            'tags' => [
                ['tag' => 'news', '_joinData' => ['active' => 1]],
                ['tag' => 'cakephp', '_joinData' => ['active' => 0]],
            ],
        ];

        $marshall = new Marshaller($this->articles);

        // Assert event options are correct
        $this->articles->Users->getEventManager()->on(
            'Model.beforeMarshal',
            function ($e, $data, $options): void {
                $this->assertArrayHasKey('validate', $options);
                $this->assertTrue($options['validate']);

                $this->assertArrayHasKey('associated', $options);
                $this->assertSame([], $options['associated']);

                $this->assertArrayHasKey('association', $options);
                $this->assertInstanceOf(Association::class, $options['association']);
            },
        );

        $this->articles->Users->getEventManager()->on(
            'Model.beforeMarshal',
            function ($e, $data, $options): void {
                $data['secret'] = 'h45h3d';
            },
        );

        $this->articles->Comments->getEventManager()->on(
            'Model.beforeMarshal',
            function ($e, $data): void {
                $data['comment'] .= ' (modified)';
            },
        );

        $this->articles->Tags->getEventManager()->on(
            'Model.beforeMarshal',
            function ($e, $data): void {
                $data['tag'] .= ' (modified)';
            },
        );

        $this->articles->Tags->junction()->getEventManager()->on(
            'Model.beforeMarshal',
            function ($e, $data): void {
                $data['modified_by'] = 1;
            },
        );

        $entity = $marshall->one($data, [
            'associated' => ['Users', 'Comments', 'Tags'],
        ]);

        $this->assertSame('h45h3d', $entity->user->secret);
        $this->assertSame('First post (modified)', $entity->comments[0]->comment);
        $this->assertSame('Second post (modified)', $entity->comments[1]->comment);
        $this->assertSame('news (modified)', $entity->tags[0]->tag);
        $this->assertSame('cakephp (modified)', $entity->tags[1]->tag);
        $this->assertSame(1, $entity->tags[0]->_joinData->modified_by);
        $this->assertSame(1, $entity->tags[1]->_joinData->modified_by);
    }

    /**
     * Test Model.afterMarshal event.
     */
    public function testAfterMarshalEvent(): void
    {
        $data = [
            'title' => 'original title',
            'body' => 'original content',
            'user' => [
                'name' => 'Robert',
                'username' => 'rob',
            ],
        ];

        $marshall = new Marshaller($this->articles);

        $this->articles->getEventManager()->on(
            'Model.afterMarshal',
            function ($e, $entity, $data, $options): void {
                $this->assertInstanceOf(Entity::class, $entity);
                $this->assertArrayHasKey('validate', $options);
                $this->assertFalse($options['isMerge']);

                $data['title'] = 'Modified title';
                $data['user']['username'] = 'robert';
                $options['associated'] = ['Users'];

                $entity->body = 'Modified body';
            },
        );

        $entity = $marshall->one($data);

        $this->assertSame('original title', $entity->title, '$data is immutable');
        $this->assertSame('Modified body', $entity->body);
        // both $options and $data are unchangeable
        $this->assertIsArray($entity->user, '$options[\'associated\'] is ignored');
        $this->assertSame('Robert', $entity->user['name']);
        $this->assertSame('rob', $entity->user['username']);
    }

    /**
     * Test Model.afterMarshal event on patchEntity.
     * when $options['fields'] is set and is empty
     */
    public function testAfterMarshalEventOnPatchEntity(): void
    {
        $data = [
            'title' => 'original title',
            'body' => 'original content',
            'user' => [
                'name' => 'Robert',
                'username' => 'rob',
            ],
        ];

        $marshall = new Marshaller($this->articles);

        $this->articles->getEventManager()->on(
            'Model.afterMarshal',
            function ($e, $entity, $data, $options): void {
                $this->assertInstanceOf(Entity::class, $entity);
                $this->assertArrayHasKey('validate', $options);
                $this->assertTrue($options['isMerge']);

                $data['title'] = 'Modified title';
                $data['user']['username'] = 'robert';
                $options['associated'] = ['Users'];

                $entity->body = 'options[fields] is empty';
                if (isset($options['fields'])) {
                    $entity->body = 'options[fields] is set';
                }
            },
        );

        // test when $options['fields'] is empty
        $entity = $this->articles->newEmptyEntity();
        $marshall->merge($entity, $data, []);

        $this->assertSame('original title', $entity->title, '$data is immutable');
        $this->assertSame('options[fields] is empty', $entity->body);
        // both $options and $data are unchangeable
        $this->assertIsArray($entity->user, '$options[\'associated\'] is ignored');
        $this->assertSame('Robert', $entity->user['name']);
        $this->assertSame('rob', $entity->user['username']);

        // test when $options['fields'] is set
        $entity = $this->articles->newEmptyEntity();
        $marshall->merge($entity, $data, ['fields' => ['title', 'body']]);

        $this->assertSame('original title', $entity->title, '$data is immutable');
        $this->assertSame('options[fields] is set', $entity->body);
    }

    /**
     * Tests that patching an association resulting in no changes, will
     * not mark the parent entity as dirty
     */
    public function testAssociationNoChanges(): void
    {
        $options = ['markClean' => true, 'isNew' => false];
        $entity = new Entity([
            'title' => 'My Title',
            'user' => new Entity([
                'username' => 'mark',
                'password' => 'not a secret',
            ], $options),
        ], $options);

        $data = [
            'body' => 'My Content',
            'user' => [
                'username' => 'mark',
                'password' => 'not a secret',
            ],
        ];
        $marshall = new Marshaller($this->articles);
        $marshall->merge($entity, $data, ['associated' => ['Users']]);
        $this->assertSame('My Content', $entity->body);
        $this->assertInstanceOf(Entity::class, $entity->user);
        $this->assertSame('mark', $entity->user->username);
        $this->assertSame('not a secret', $entity->user->password);
        $this->assertFalse($entity->isDirty('user'));
        $this->assertTrue($entity->user->isNew());
    }

    /**
     * Test that primary key meta data is being read from the table
     * and not the schema reflection when handling belongsToMany associations.
     */
    public function testEnsurePrimaryKeyBeingReadFromTableForHandlingEmptyStringPrimaryKey(): void
    {
        $data = [
            'id' => '',
        ];

        $articles = $this->getTableLocator()->get('Articles');
        $articles->getSchema()->dropConstraint('primary');
        $articles->setPrimaryKey('id');

        $marshall = new Marshaller($articles);
        $result = $marshall->one($data);

        $this->assertFalse($result->isDirty('id'));
        $this->assertNull($result->id);
    }

    /**
     * Test that primary key meta data is being read from the table
     * and not the schema reflection when handling belongsToMany associations.
     */
    public function testEnsurePrimaryKeyBeingReadFromTableWhenLoadingBelongsToManyRecordsByPrimaryKey(): void
    {
        $data = [
            'tags' => [
                [
                    'id' => 1,
                ],
                [
                    'id' => 2,
                ],
            ],
        ];

        $tags = $this->getTableLocator()->get('Tags');
        $tags->getSchema()->dropConstraint('primary');
        $tags->setPrimaryKey('id');

        $marshall = new Marshaller($this->articles);
        $result = $marshall->one($data, ['associated' => ['Tags']]);

        $expected = [
            'tags' => [
                [
                    'id' => 1,
                    'name' => 'tag1',
                    'description' => 'A big description',
                    'created' => new DateTime('2016-01-01 00:00'),
                ],
                [
                    'id' => 2,
                    'name' => 'tag2',
                    'description' => 'Another big description',
                    'created' => new DateTime('2016-01-01 00:00'),
                ],
            ],
        ];
        $this->assertEquals($expected, $result->toArray());
    }

    /**
     * Tests that ID values are being bound with the correct type when loading associated records.
     */
    public function testInvalidTypesWhenLoadingAssociatedByIds(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot convert value `foobar` of type `string` to int');

        $data = [
            'title' => 'article',
            'body' => 'some content',
            'comments' => [
                '_ids' => ['foobar'],
            ],
        ];

        $marshaller = new Marshaller($this->articles);
        $marshaller->one($data, ['associated' => ['Comments']]);
    }

    /**
     * Tests that composite ID values are being bound with the correct type when loading associated records.
     */
    public function testInvalidTypesWhenLoadingAssociatedByCompositeIds(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot convert value `foo` of type `string` to int');

        $data = [
            'title' => 'article',
            'body' => 'some content',
            'comments' => [
                '_ids' => [['foo', 'bar']],
            ],
        ];

        $this->articles->Comments->setPrimaryKey(['id', 'article_id']);

        $marshaller = new Marshaller($this->articles);
        $marshaller->one($data, ['associated' => ['Comments']]);
    }
}
