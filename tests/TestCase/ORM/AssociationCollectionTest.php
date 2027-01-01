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

use Cake\Core\Exception\CakeException;
use Cake\ORM\Association\BelongsTo;
use Cake\ORM\Association\BelongsToMany;
use Cake\ORM\Association\BelongsToManyOptions;
use Cake\ORM\Association\BelongsToOptions;
use Cake\ORM\Association\HasMany;
use Cake\ORM\Association\HasManyOptions;
use Cake\ORM\Association\HasOne;
use Cake\ORM\Association\HasOneOptions;
use Cake\ORM\AssociationCollection;
use Cake\ORM\AssociationOptions;
use Cake\ORM\Entity;
use Cake\ORM\Enum\SaveStrategy;
use Cake\ORM\Locator\LocatorInterface;
use Cake\ORM\Table;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * AssociationCollection test case.
 */
class AssociationCollectionTest extends TestCase
{
    /**
     * @var AssociationCollection
     */
    protected $associations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->associations = new AssociationCollection();
    }

    public function testConstructor(): void
    {
        $this->assertSame($this->getTableLocator(), $this->associations->getTableLocator());

        $tableLocator = Mockery::mock(LocatorInterface::class);
        $associations = new AssociationCollection($tableLocator);
        $this->assertSame($tableLocator, $associations->getTableLocator());
    }

    /**
     * Test the simple add/has and get methods.
     */
    public function testAddHasRemoveAndGet(): void
    {
        $this->assertFalse($this->associations->has('users'));
        $this->assertFalse($this->associations->has('Users'));

        $this->assertNull($this->associations->get('users'));
        $this->assertNull($this->associations->get('Users'));

        $belongsTo = new BelongsTo('', new Table());
        $this->assertSame($belongsTo, $this->associations->add('Users', $belongsTo));
        $this->assertFalse($this->associations->has('users'));
        $this->assertTrue($this->associations->has('Users'));

        $this->assertSame($belongsTo, $this->associations->get('Users'));

        $this->associations->remove('Users');

        $this->assertFalse($this->associations->has('Users'));
        $this->assertNull($this->associations->get('Users'));
    }

    /**
     * Test the load method.
     */
    public function testLoad(): void
    {
        $this->associations->load(BelongsTo::class, 'Users', new Table());
        $this->assertTrue($this->associations->has('Users'));
        $this->assertInstanceOf(BelongsTo::class, $this->associations->get('Users'));
        $this->assertSame($this->associations->getTableLocator(), $this->associations->get('Users')->getTableLocator());
    }

    /**
     * Test the load method with custom locator.
     */
    public function testLoadCustomLocator(): void
    {
        $locator = Mockery::mock(LocatorInterface::class);
        $table = new Table(['alias' => 'Users', 'table' => 'users']);
        $this->associations->load(BelongsTo::class, 'Users', $table, [
            'tableLocator' => $locator,
        ]);
        $this->assertTrue($this->associations->has('Users'));
        $this->assertInstanceOf(BelongsTo::class, $this->associations->get('Users'));
        $this->assertSame($locator, $this->associations->get('Users')->getTableLocator());
    }

    public function testDirectConstructionResolvesSpecificOptions(): void
    {
        $table = new Table();
        $classes = [
            BelongsTo::class => BelongsToOptions::class,
            HasOne::class => HasOneOptions::class,
            HasMany::class => HasManyOptions::class,
            BelongsToMany::class => BelongsToManyOptions::class,
        ];
        foreach ($classes as $class => $optionsClass) {
            $config = ['className' => 'Users', 'custom' => true, 'extra' => 'legacy'];
            $expected = new $optionsClass(className: 'Users', extra: ['custom' => true, 'extra' => 'legacy']);
            $association = Mockery::mock($class . '[options]', ['Users', $table])
                ->shouldAllowMockingProtectedMethods();
            $association->shouldReceive('options')->once()->with(Mockery::isEqual($expected));

            $association->__construct('Users', $table, $config);
        }
    }

    public function testExtraKeysDoNotOverrideCascadeDefaults(): void
    {
        $options = new HasManyOptions(extra: ['dependent' => true, 'cascadeCallbacks' => true]);
        $comments = new HasMany('Comments', new Table(), $options);

        $this->assertFalse($comments->getDependent());
        $this->assertFalse($comments->getCascadeCallbacks());
    }

    public function testCustomKeysMatchingPrivatePropertiesRemainInExtra(): void
    {
        $options = new class extends HasManyOptions {
            private string $custom = 'private';

            public function getCustom(): string
            {
                return $this->custom;
            }
        };
        $resolved = $options->resolve(['custom' => 'public']);

        $this->assertSame('private', $resolved->getCustom());
        $this->assertSame(['custom' => 'public'], $resolved->extra);
        $this->assertSame([], $options->extra);
    }

    public function testRejectsMismatchedOptions(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new HasMany('Comments', new Table(), new BelongsToManyOptions(through: 'CommentsTags'));
    }

    public function testUnrelatedOptionsRemainAvailableToCustomAssociations(): void
    {
        $association = new class ('Users', new Table(), ['through' => 'custom', 'dependent' => true]) extends BelongsTo {
            public AssociationOptions $received;

            protected function options(AssociationOptions $options): void
            {
                $this->received = $options;
            }
        };

        $this->assertInstanceOf(BelongsToOptions::class, $association->received);
        $this->assertSame('custom', $association->received->extra['through']);
        $this->assertTrue($association->getDependent());

        $loaded = $this->associations->load($association::class, 'Authors', new Table(), ['through' => 'other']);
        $this->assertInstanceOf(BelongsToOptions::class, $loaded->received);
        $this->assertSame('other', $loaded->received->extra['through']);
    }

    public function testReusingOptionsPreservesDefaultsAndIsolatesSetters(): void
    {
        $table = new Table();
        $options = new HasManyOptions(foreignKey: 'article_id');
        $comments = $this->associations->load(HasMany::class, 'Comments', $table, $options);
        $replies = $this->associations->load(HasMany::class, 'Replies', $table, $options);
        $tags = $this->associations->load(BelongsToMany::class, 'Tags', $table, new BelongsToManyOptions(
            foreignKey: 'article_id',
        ));

        $this->assertFalse($comments->getDependent());
        $this->assertTrue($tags->getDependent());
        $this->assertSame(SaveStrategy::APPEND, $comments->getSaveStrategy());
        $this->assertSame(SaveStrategy::REPLACE, $tags->getSaveStrategy());

        $comments->setForeignKey('parent_id')->setDependent(true);
        $this->assertSame('parent_id', $comments->getForeignKey());
        $this->assertFalse($replies->getDependent());
        $this->assertSame('article_id', $replies->getForeignKey());
        $this->assertSame('article_id', $tags->getForeignKey());
        $this->assertSame('article_id', $options->foreignKey);
        $this->assertNull($options->dependent);
    }

    /**
     * Test removeAll method
     */
    public function testRemoveAll(): void
    {
        $this->assertEmpty($this->associations->keys());

        $belongsTo = new BelongsTo('', new Table());
        $this->assertSame($belongsTo, $this->associations->add('Users', $belongsTo));
        $belongsToMany = new BelongsToMany('', new Table());
        $this->assertSame($belongsToMany, $this->associations->add('Cart', $belongsToMany));

        $this->associations->removeAll();
        $this->assertEmpty($this->associations->keys());
    }

    /**
     * Test getting associations by property.
     */
    public function testGetByProperty(): void
    {
        $table = new Table(['alias' => 'Clients', 'table' => 'clients']);
        $table->setSchema([]);
        $belongsTo = new BelongsTo('Users', $table);
        $this->assertSame('user', $belongsTo->getProperty());
        $this->associations->add('Users', $belongsTo);
        $this->assertNull($this->associations->get('user'));

        $this->assertSame($belongsTo, $this->associations->getByProperty('user'));
    }

    /**
     * Test associations with plugin names.
     */
    public function testAddHasRemoveGetWithPlugin(): void
    {
        $this->assertFalse($this->associations->has('Photos.Photos'));
        $this->assertFalse($this->associations->has('Photos'));

        $belongsTo = new BelongsTo('', new Table());
        $this->assertSame($belongsTo, $this->associations->add('Photos.Photos', $belongsTo));
        $this->assertTrue($this->associations->has('Photos'));
        $this->assertFalse($this->associations->has('Photos.Photos'));
    }

    /**
     * Test keys()
     */
    public function testKeys(): void
    {
        $belongsTo = new BelongsTo('', new Table());
        $this->associations->add('Users', $belongsTo);
        $this->associations->add('Categories', $belongsTo);
        $this->assertEquals(['Users', 'Categories'], $this->associations->keys());

        $this->associations->remove('Categories');
        $this->assertEquals(['Users'], $this->associations->keys());
    }

    /**
     *  Data provider for AssociationCollection::getByType
     */
    public static function associationCollectionType(): array
    {
        return [
            ['BelongsTo', 'BelongsToMany'],
            ['belongsTo', 'belongsToMany'],
            ['belongsto', 'belongstomany'],
        ];
    }

    /**
     * Test getting association names by getByType.
     */
    #[DataProvider('associationCollectionType')]
    public function testGetByType(string $belongsToStr, string $belongsToManyStr): void
    {
        $belongsTo = new BelongsTo('', new Table());
        $this->associations->add('Users', $belongsTo);

        $belongsToMany = new BelongsToMany('', new Table());
        $this->associations->add('Tags', $belongsToMany);

        $this->assertSame([$belongsTo], $this->associations->getByType($belongsToStr));
        $this->assertSame([$belongsToMany], $this->associations->getByType($belongsToManyStr));
        $this->assertSame([$belongsTo, $belongsToMany], $this->associations->getByType([$belongsToStr, $belongsToManyStr]));
    }

    /**
     * Type should return empty array.
     */
    public function testHasTypeReturnsEmptyArray(): void
    {
        foreach (['HasMany', 'hasMany', 'FooBar', 'DoesNotExist'] as $value) {
            $this->assertSame([], $this->associations->getByType($value));
        }
    }

    /**
     * test cascading deletes.
     */
    public function testCascadeDelete(): void
    {
        $table = new Table(['alias' => 'Users', 'table' => 'users']);
        $mockOne = Mockery::mock(new BelongsTo('', $table))->makePartial();
        $mockTwo = Mockery::mock(new HasMany('', $table))->makePartial();

        $entity = new Entity();
        $options = ['option' => 'value'];
        $this->associations->add('One', $mockOne);
        $this->associations->add('Two', $mockTwo);

        $mockOne->shouldReceive('cascadeDelete')
            ->once()
            ->with($entity, $options)
            ->andReturn(true);

        $mockTwo->shouldReceive('cascadeDelete')
            ->once()
            ->with($entity, $options)
            ->andReturn(true);

        $result = $this->associations->cascadeDelete($entity, $options);
        $this->assertTrue($result);
    }

    /**
     * Test saving parent associations
     */
    public function testSaveParents(): void
    {
        $table = new Table(['alias' => 'Users', 'table' => 'users']);
        $table->setSchema([]);
        $mockOne = Mockery::mock(new BelongsTo('Parent', $table))->makePartial();
        $mockTwo = Mockery::mock(new HasMany('Child', $table))->makePartial();

        $this->associations->add('Parent', $mockOne);
        $this->associations->add('Child', $mockTwo);

        $entity = new Entity();
        $entity->set('parent', ['key' => 'value']);
        $entity->set('child', ['key' => 'value']);

        $options = ['option' => 'value'];

        $mockOne->shouldReceive('saveAssociated')
            ->once()
            ->with($entity, $options)
            ->andReturn($entity);

        $mockTwo->shouldReceive('saveAssociated')->never();

        $result = $this->associations->saveParents(
            $table,
            $entity,
            ['Parent', 'Child'],
            $options,
        );
        $this->assertTrue($result, 'Save should work.');
    }

    /**
     * Test saving filtered parent associations.
     */
    public function testSaveParentsFiltered(): void
    {
        $table = new Table(['alias' => 'Users', 'table' => 'users']);
        $table->setSchema([]);
        $mockOne = Mockery::mock(new BelongsTo('Parents', $table))->makePartial();
        $mockTwo = Mockery::mock(new BelongsTo('Categories', $table))->makePartial();

        $this->associations->add('Parents', $mockOne);
        $this->associations->add('Categories', $mockTwo);

        $entity = new Entity();
        $entity->set('parent', ['key' => 'value']);
        $entity->set('category', ['key' => 'value']);

        $options = ['atomic' => true];

        $mockOne->shouldReceive('saveAssociated')
            ->once()
            ->with($entity, ['atomic' => true, 'associated' => ['Others']])
            ->andReturn($entity);

        $mockTwo->shouldReceive('saveAssociated')->never();

        $result = $this->associations->saveParents(
            $table,
            $entity,
            ['Parents' => ['associated' => ['Others']]],
            $options,
        );
        $this->assertTrue($result, 'Save should work.');
    }

    /**
     * Test saving filtered child associations.
     */
    public function testSaveChildrenFiltered(): void
    {
        $table = new Table(['alias' => 'Users', 'table' => 'users']);
        $table->setSchema([]);
        $mockOne = Mockery::mock(new HasMany('Comments', $table))->makePartial();
        $mockTwo = Mockery::mock(new HasOne('Profiles', $table))->makePartial();

        $this->associations->add('Comments', $mockOne);
        $this->associations->add('Profiles', $mockTwo);

        $entity = new Entity();
        $entity->set('comments', ['key' => 'value']);
        $entity->set('profile', ['key' => 'value']);

        $options = ['atomic' => true];

        $mockOne->shouldReceive('saveAssociated')
            ->once()
            ->with($entity, $options + ['associated' => ['Other']])
            ->andReturn($entity);

        $mockTwo->shouldReceive('saveAssociated')->never();

        $result = $this->associations->saveChildren(
            $table,
            $entity,
            ['Comments' => ['associated' => ['Other']]],
            $options,
        );
        $this->assertTrue($result, 'Should succeed.');
    }

    /**
     * Test exceptional case.
     */
    public function testErrorOnUnknownAlias(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot save `Profiles`, it is not associated to `Users`');
        $table = new Table(['alias' => 'Users', 'table' => 'users']);

        $entity = new Entity();
        $entity->set('profile', ['key' => 'value']);

        $this->associations->saveChildren(
            $table,
            $entity,
            ['Profiles'],
            ['atomic' => true],
        );
    }

    /**
     * Tests the normalizeKeys method
     */
    public function testNormalizeKeys(): void
    {
        $this->assertSame([], $this->associations->normalizeKeys([]));
        $this->assertSame([], $this->associations->normalizeKeys(false));

        $assocs = ['a', 'b', 'd' => ['associated' => ['something']]];
        $expected = ['a' => [], 'b' => [], 'd' => ['associated' => ['something']]];
        $this->assertSame($expected, $this->associations->normalizeKeys($assocs));

        $assocs = ['a', 'b', 'd' => ['something']];
        $expected = ['a' => [], 'b' => [], 'd' => ['associated' => ['something' => []]]];
        $this->assertSame($expected, $this->associations->normalizeKeys($assocs));

        $belongsTo = new BelongsTo('', new Table());
        $this->associations->add('users', $belongsTo);
        $this->associations->add('categories', $belongsTo);
        $expected = ['users' => [], 'categories' => []];
        $this->assertSame($expected, $this->associations->normalizeKeys(true));
    }

    /**
     * Ensure that the association collection can be iterated.
     */
    public function testAssociationsCanBeIterated(): void
    {
        $belongsTo = new BelongsTo('', new Table());
        $this->associations->add('Users', $belongsTo);
        $belongsToMany = new BelongsToMany('', new Table());
        $this->associations->add('Cart', $belongsToMany);

        $expected = ['Users' => $belongsTo, 'Cart' => $belongsToMany];
        $result = iterator_to_array($this->associations, true);
        $this->assertSame($expected, $result);
    }

    public function testExceptionOnDuplicateAlias(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('Association alias `Users` is already set.');

        $belongsTo = new BelongsTo('Test', new Table());
        $this->associations->add('Users', $belongsTo);
        $this->associations->add('Users', $belongsTo);
    }
}
