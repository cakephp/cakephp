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
namespace Cake\Test\TestCase\ORM;

use Cake\Core\Reflection\PropertyMetadataFactory;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\EntityMetadata;
use Cake\Datasource\EntityTrait;
use Cake\Datasource\Enum\GuardMode;
use Cake\Datasource\Exception\MissingPropertyException;
use Cake\ORM\Entity;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use Mockery;
use ReflectionClass;
use ReflectionProperty;
use stdClass;
use TestApp\Core\PropertyMetadataParent;
use TestApp\Model\Entity\ProtectedUser;
use TestApp\Model\Entity\UserWithProps;

/**
 * Entity with concrete properties test case.
 */
// phpcs:ignoreFile - PHPCS barfs on this file for some reason
class EntityWithConcretePropertiesTest extends TestCase
{
    /**
     * Tests setting a single property in an entity without custom setters
     */
    public function testSetOneParamNoSetters(): void
    {
        $entity = new class extends Entity {
            protected int $id;
            protected string $foo;
        };

        $this->assertNull($entity->getOriginal('foo'));
        $entity->set('foo', 'bar', ['asOriginal' => true]);
        $this->assertSame('bar', $entity->foo);
        $this->assertSame('bar', $entity->getOriginal('foo'));

        $entity->set('foo', 'baz');
        $this->assertSame('baz', $entity->foo);
        $this->assertSame('bar', $entity->getOriginal('foo'));

        $entity->set('id', 1, ['asOriginal' => true]);
        $this->assertSame(1, $entity->id);
        $this->assertSame(1, $entity->getOriginal('id'));
        $this->assertSame('bar', $entity->getOriginal('foo'));

        // Test setting restricted properties does not cause issues.
        $entity->set('virtual', 'value');
        $this->assertSame('value', $entity->virtual);
    }

    /**
     * Tests patching entity without custom setters
     */
    public function testPatchPropertiesNoSetters(): void
    {
        $entity = new class extends Entity {
            protected int $id;
            protected string $foo;
            protected int $thing;
        };
        $entity->setPatchable('*', true);

        $entity->patch(['foo' => 'bar', 'id' => 1], ['asOriginal' => true]);
        $this->assertSame('bar', $entity->foo);
        $this->assertSame(1, $entity->id);

        $entity->patch(['foo' => 'baz', 'id' => 2, 'thing' => 3]);
        $this->assertSame('baz', $entity->foo);
        $this->assertSame(2, $entity->id);
        $this->assertSame(3, $entity->thing);
        $this->assertSame('bar', $entity->getOriginal('foo'));
        $this->assertSame(1, $entity->getOriginal('id'));
    }

    /**
     * Test that getOriginal() retains falsey values.
     */
    public function testGetOriginal(): void
    {
        $entity = new class (['false' => false, 'null' => null, 'zero' => 0, 'empty' => ''], ['markNew' => true], ) extends Entity {
            protected bool|string $false;
            protected ?string $null;
            protected int|string $zero;
            protected string $empty;
        };

        $this->assertNull($entity->getOriginal('null'));
        $this->assertFalse($entity->getOriginal('false'));
        $this->assertSame(0, $entity->getOriginal('zero'));
        $this->assertSame('', $entity->getOriginal('empty'));

        $entity->patch(['false' => 'y', 'null' => 'y', 'zero' => 'y', 'empty' => '']);
        $this->assertNull($entity->getOriginal('null'));
        $this->assertFalse($entity->getOriginal('false'));
        $this->assertSame(0, $entity->getOriginal('zero'));
        $this->assertSame('', $entity->getOriginal('empty'));
    }

    /**
     * Test that getOriginal throws an exception for fields without original value
     * when called with second parameter "false"
     */
    public function testGetOriginalFallback(): void
    {
        $entity = new class (['foo' => 'foo', 'bar' => 'bar'], ['markNew' => true], ) extends Entity {
            protected string $foo;
            protected string $bar;
        };

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot retrieve original value for field `baz`');
        $entity->getOriginal('baz', false);
    }

    /**
     * Test extractOriginal()
     */
    public function testExtractOriginal(): void
    {
        $entity = new class (['id' => 1, 'title' => 'original', 'body' => 'no', 'null' => null], ['markNew' => true]) extends Entity {
            protected int $id;
            protected string $title;
            protected string $body;
            protected ?string $null;
            protected $extra;
        };
        $entity->set('body', 'updated body');
        $result = $entity->extractOriginal(['id', 'title', 'body', 'null', 'undefined']);
        $expected = [
            'id' => 1,
            'title' => 'original',
            'body' => 'no',
            'null' => null,
        ];
        $this->assertEquals($expected, $result);

        $result = $entity->extractOriginalChanged(['id', 'title', 'body', 'null', 'undefined']);
        $expected = [
            'body' => 'no',
        ];
        $this->assertEquals($expected, $result);

        $entity->set('null', 'not null');
        $result = $entity->extractOriginalChanged(['id', 'title', 'body', 'null', 'undefined']);
        $expected = [
            'null' => null,
            'body' => 'no',
        ];
        $this->assertEquals($expected, $result);
    }

    /**
     * Test that all original values are returned properly
     */
    public function testExtractOriginalValues(): void
    {
        $entity = new class (['id' => 1, 'title' => 'original', 'body' => 'no', 'null' => null], ['markNew' => true]) extends Entity {
            protected int $id;
            protected string $title;
            protected string $body;
            protected ?string $null;
            protected $extra;
        };
        $entity->set('body', 'updated body');
        $result = $entity->getOriginalValues();
        $expected = [
            'id' => 1,
            'title' => 'original',
            'body' => 'no',
            'null' => null,
        ];
        $this->assertEquals($expected, $result);
    }

    /**
     * Tests setting a single property using a setter function
     */
    public function testSetOneParamWithSetter(): void
    {
        $entity = new class extends Entity {
            protected ?string $name {
                set(?string $name) {
                    $this->name = 'Dr. ' . $name;
                }
            }
        };
        $entity->set('name', 'Jones');
        $this->assertSame('Dr. Jones', $entity->name);
    }

    /**
     * Tests patching entity with multiple properties using a setter function
     */
    public function testPatchWithSetter(): void
    {
        $entity = new class extends Entity {
            protected ?string $name {
                set(?string $name) {
                    $this->name = 'Dr. ' . $name;
                }
            }

            protected ?array $stuff {
                set(?array $stuff) {
                    $this->stuff = ['c', 'd'];
                }
            }
        };

        $entity->setPatchable('*', true);
        $entity->patch(['name' => 'Jones', 'stuff' => ['a', 'b']]);
        $this->assertSame('Dr. Jones', $entity->name);
        $this->assertEquals(['c', 'd'], $entity->stuff);
    }

    /**
     * Tests getting properties with no custom getters
     */
    public function testGetNoGetters(): void
    {
        $entity = new class (['id' => 1, 'foo' => 'bar']) extends Entity {
            protected int $id;
            protected string $foo;
        };
        $this->assertSame(1, $entity->get('id'));
        $this->assertSame('bar', $entity->get('foo'));
    }

    /**
     * Test that accessing missing property via magic getter throws exception
     */
    public function testMissingPropertyException(): void
    {
        $this->expectException(MissingPropertyException::class);
        $this->expectExceptionMessage('Property `not_present` does not exist for the entity');

        $entity = new class (['is_present' => null]) extends Entity {
            protected bool $requireFieldPresence = true;
        };
        $entity->not_present;
    }

    public function testNoMissingPropertyException(): void
    {
        $entity = new Entity();
        $this->assertNull($entity->get('not_present'));

        $entity = new class (['is_present' => null]) extends Entity {
            protected ?bool $is_present;
        };
        $this->assertNull($entity->get('is_present'));

        $entity = new class extends Entity {
            protected array $virtual = [
                'bonus',
            ];

            protected $bonus {
                get => 'bonus';
            }
        };
        $this->assertSame('bonus', $entity->get('bonus'));
    }

    /**
     * Tests get with custom getter
     */
    public function testGetCustomGetters(): void
    {
        $entity = new class extends Entity {
            protected $name {
                get => 'Dr. ' . $this->name;
            }
        };
        $entity->set('name', 'Jones');
        $this->assertSame('Dr. Jones', $entity->get('name'));
    }

    /**
     * Tests get with custom getter
     */
    public function testGetCustomGettersAfterSet(): void
    {
        $entity = new class extends Entity {
            protected $name {
                get => 'Dr. ' . $this->name;
            }
        };
        $entity->set('name', 'Jones');
        $this->assertSame('Dr. Jones', $entity->get('name'));

        $entity->set('name', 'Mark');
        $this->assertSame('Dr. Mark', $entity->get('name'));
    }

    /**
     * Test getting camelcased virtual fields.
     */
    public function testGetCamelCasedProperties(): void
    {
        $entity = new class extends Entity {
            protected $list_id_name {
                get => 'A name';
            }
        };
        $entity->setVirtual(['list_id_name']);
        $this->assertSame('A name', $entity->list_id_name);
    }

    /**
     * Test magic property setting with no custom setter
     */
    public function testMagicSet(): void
    {
        $entity = new class extends Entity {
            protected string $name;
        };
        $entity->name = 'Jones';
        $this->assertSame('Jones', $entity->name);
        $entity->name = 'George';
        $this->assertSame('George', $entity->name);
    }

    /**
     * Tests magic set with custom setter function
     */
    public function testMagicSetWithSetter(): void
    {
        $entity = new class extends Entity {
            protected ?string $name {
                set(?string $name) {
                    $this->name = 'Dr. ' . $name;
                }
            }
        };
        $entity->name = 'Jones';
        $this->assertSame('Dr. Jones', $entity->name);
    }

    /**
     * Tests magic set with custom setter function using a Title cased property
     */
    public function testMagicSetWithSetterTitleCase(): void
    {
        $entity = new class extends Entity {
            protected ?string $Name {
                set(?string $name) {
                    $this->Name = 'Dr. ' . $name;
                }
            }
        };
        $entity->Name = 'Jones';
        $this->assertSame('Dr. Jones', $entity->Name);
    }

    /**
     * Tests the magic getter with a custom getter function
     */
    public function testMagicGetWithGetter(): void
    {
        $entity = new class extends Entity {
            protected $name {
                get => 'Dr. ' . $this->name;
            }
        };
        $entity->set('name', 'Jones');
        $this->assertSame('Dr. Jones', $entity->name);
    }

    /**
     * Tests magic get with custom getter function using a Title cased property
     */
    public function testMagicGetWithGetterTitleCase(): void
    {
        $entity = new class extends Entity {
            protected $Name {
                get => 'Dr. ' . $this->Name;
            }
        };
        $entity->set('Name', 'Jones');
        $this->assertSame('Dr. Jones', $entity->Name);
    }

    /**
     * Test indirectly modifying internal properties
     */
    public function testIndirectModificationFailure(): void
    {
        $entity = new class extends Entity {
            protected array $things;
        };
        $entity->things = ['a', 'b'];
        $entity->things[] = 'c';
        $this->assertEquals(['a', 'b'], $entity->things);

        $entity->things = array_merge($entity->things, ['c']);
        $this->assertEquals(['a', 'b', 'c'], $entity->things);
    }

    /**
     * Tests has() method
     */
    public function testHas(): void
    {
        $entity = new class (['id' => 1]) extends Entity {
            protected $id;
            protected $name;
            protected $foo;
            protected ?string $typed;
            public string $readonly {
                get => 'virtual';
            }
        };
        $entity->name = 'Juan';
        $entity->foo = null;
        $this->assertTrue($entity->has('id'));
        $this->assertTrue($entity->has('name'));
        $this->assertTrue($entity->has('foo'));
        $this->assertTrue($entity->has('readonly'));
        $this->assertFalse($entity->has('typed'));
        $this->assertFalse($entity->has('last_name'));

        $entity->typed = null;
        $this->assertTrue($entity->has('typed'));

        $this->assertTrue($entity->has(['id']));
        $this->assertTrue($entity->has(['id', 'name']));
        $this->assertTrue($entity->has(['id', 'foo']));
        $this->assertFalse($entity->has(['id', 'nope']));
    }

    /**
     * Tests unset one property at a time
     */
    public function testUnset(): void
    {
        $entity = new class (['id' => 1, 'name' => 'bar']) extends Entity {
            protected int $id;
            protected string $name = 'admad';
        };
        $entity->unset('id');
        $this->assertFalse($entity->has('id'));
        $this->assertTrue($entity->has('name'));
        $entity->unset('name');
        $this->assertFalse($entity->has('name'));

        $this->assertSame([], $entity->toArray());
    }

    /**
     * Unsetting a property should not mark it as dirty.
     */
    public function testUnsetMakesClean(): void
    {
        $entity = new class (['id' => 1, 'name' => 'bar']) extends Entity {
            protected $id;
            protected $name;
        };
        $this->assertTrue($entity->isDirty('name'));
        $entity->unset('name');
        $this->assertFalse($entity->isDirty('name'), 'Removed properties are not dirty.');
    }

    /**
     * Tests the magic __isset() method
     */
    public function testMagicIsset(): void
    {
        $entity = new class (['id' => 1, 'name' => 'Juan', 'foo' => null]) extends Entity {
            protected int $id;
            protected string $name;
            protected ?string $foo;
        };
        $this->assertTrue(isset($entity->id));
        $this->assertTrue(isset($entity->name));
        $this->assertFalse(isset($entity->foo));
        $this->assertFalse(isset($entity->thing));
    }

    /**
     * Tests isset with array access
     */
    public function testIssetArrayPatchable(): void
    {
        $entity = new class (['id' => 1, 'name' => 'Juan', 'foo' => null]) extends Entity {
            protected int $id;
            protected string $name;
            protected ?string $foo;
        };
        $this->assertArrayHasKey('id', $entity);
        $this->assertArrayHasKey('name', $entity);
        $this->assertArrayNotHasKey('foo', $entity);
    }

    /**
     * Tests serializing an entity as JSON
     */
    public function testJsonSerialize(): void
    {
        $data = ['name' => 'James', 'age' => 20, 'phones' => ['123', '457']];
        $entity = new class ($data) extends Entity {
            protected string $name;
            protected int $age;
            protected array $phones;
        };
        $this->assertEquals(json_encode($data), json_encode($entity));
    }

    /**
     * Tests serializing an entity as PHP
     */
    public function testPhpSerialize(): void
    {
        $data = ['username' => 'james', 'password' => 'mypass', 'articles' => ['123', '457']];
        $entity = new UserWithProps($data);
        $copy = unserialize(serialize($entity));
        $this->assertInstanceOf(Entity::class, $copy);
        $this->assertEquals($data, $copy->toArray());
    }

    /**
     * Tests that jsonSerialize is called recursively for contained entities
     */
    public function testJsonSerializeRecursive(): void
    {
        $phone = $this->getMockBuilder(Entity::class)
            ->onlyMethods(['jsonSerialize'])
            ->getMock();
        $phone->expects($this->once())->method('jsonSerialize')->willReturn(['something']);
        $data = ['name' => 'James', 'age' => 20, 'phone' => $phone];
        $entity = new class ($data) extends Entity {
            protected string $name;
            protected int $age;
            protected Entity $phone;
        };
        $expected = ['name' => 'James', 'age' => 20, 'phone' => ['something']];
        $this->assertEquals(json_encode($expected), json_encode($entity));
    }

    /**
     * Tests the extract method
     */
    public function testExtract(): void
    {
        $entity = new class (['id' => 1, 'title' => 'Foo', 'author_id' => 3]) extends Entity {
            protected int $id;
            protected string $title;
            protected int $author_id;
        };
        $expected = ['author_id' => 3, 'title' => 'Foo'];
        $this->assertEquals($expected, $entity->extract(['author_id', 'title']));

        $expected = ['id' => 1];
        $this->assertEquals($expected, $entity->extract(['id']));

        $expected = [];
        $this->assertEquals($expected, $entity->extract([]));

        $expected = ['craziness' => null];
        $entity = new Entity();
        $this->assertEquals($expected, $entity->extract(['craziness']));
    }

    public function testExtractNonExistent(): void
    {
        $entity = new class extends Entity {};
        $this->assertSame(['craziness' => null], $entity->extract(['craziness']));
    }

    /**
     * Tests isDirty() method on a newly created object
     */
    public function testIsDirty(): void
    {
        $entity = new class (['id' => 1, 'title' => 'Foo', 'author_id' => 3]) extends Entity {
            protected int $id;
            protected string $title;
            protected int $author_id;
            protected ?bool $is_approved = null;
        };
        $this->assertTrue($entity->isDirty('id'));
        $this->assertTrue($entity->isDirty('title'));
        $this->assertTrue($entity->isDirty('author_id'));
        $this->assertFalse($entity->isDirty('is_approved'));

        $this->assertTrue($entity->isDirty());

        $entity->setDirty('id', false);
        $this->assertFalse($entity->isDirty('id'));
        $this->assertTrue($entity->isDirty('title'));

        $entity->setDirty('title', false);
        $this->assertFalse($entity->isDirty('title'));
        $this->assertTrue($entity->isDirty(), 'should be dirty, one field left');

        $entity->setDirty('author_id', false);
        $this->assertFalse($entity->isDirty(), 'all fields are clean.');

        $entity->is_approved = true;
        $this->assertTrue($entity->isDirty('is_approved'));

        $entity2 = new class (['id' => 1, 'title' => 'Foo'], ['markClean' => true]) extends Entity {
            protected int $id;
            protected string $title;
            protected ?bool $is_approved = null;
        };
        $this->assertFalse($entity2->isDirty());
        $this->assertFalse($entity2->isDirty('title'));

        $entity2->is_approved = true;
        $this->assertTrue($entity2->isDirty('is_approved'));

        $this->assertTrue($entity2->isDirty());

        $entity2->title = 'bar';
        $this->assertTrue($entity2->isDirty('title'));

        $entity = new Entity(['title' => 'foo']);
        $this->assertTrue($entity->isDirty('title'));
    }

    /**
     * Test setDirty().
     */
    public function testSetDirty(): void
    {
        $entity = new class (['id' => 1, 'title' => 'Foo', 'author_id' => 3], ['markClean' => true]) extends Entity {
            protected int $id;
            protected string $title;
            protected int $author_id;
        };

        $this->assertFalse($entity->isDirty());
        $this->assertSame($entity, $entity->setDirty('title'));
        $this->assertSame($entity, $entity->setDirty('id', false));

        $entity->setErrors(['title' => ['badness']]);
        $entity->setDirty('title', true);
        $this->assertEmpty($entity->getErrors(), 'Making a field dirty clears errors.');
    }

    /**
     * Tests dirty() when altering properties values and adding new ones
     */
    public function testDirtyChangingProperties(): void
    {
        $entity = new class (['title' => 'Foo']) extends Entity {
            protected string $title;
            protected string $something;
        };

        $entity->setDirty('title', false);
        $this->assertFalse($entity->isDirty('title'));

        $entity->set('title', 'Foo');
        $this->assertFalse($entity->isDirty('title'));

        $entity->set('title', 'Bar');
        $this->assertTrue($entity->isDirty('title'));

        $entity->set('something', 'else');
        $this->assertTrue($entity->isDirty('something'));
    }

    /**
     * Tests extract only dirty properties
     */
    public function testExtractDirty(): void
    {
        $entity = new class (['id' => 1, 'title' => 'Foo', 'author_id' => 3]) extends Entity {
            protected $id;
            protected $title;
            protected $author_id;
        };
        $entity->setDirty('id', false);
        $entity->setDirty('title', false);
        $expected = ['author_id' => 3];
        $result = $entity->extract(['id', 'title', 'author_id'], true);
        $this->assertEquals($expected, $result);
    }

    /**
     * Tests the getDirty method
     */
    public function testGetDirty(): void
    {
        $entity = new class (['id' => 1, 'title' => 'Foo', 'author_id' => 3]) extends Entity {
            protected $id;
            protected $title;
            protected $author_id;
        };

        $expected = [
            'id',
            'title',
            'author_id',
        ];
        $this->assertSame($expected, $entity->getDirty());
    }

    /**
     * Tests the clean method
     */
    public function testClean(): void
    {
        $entity = new class (['id' => 1, 'title' => 'Foo', 'author_id' => 3]) extends Entity {
            protected $id;
            protected $title;
            protected $author_id;
        };
        $this->assertTrue($entity->isDirty('id'));
        $this->assertTrue($entity->isDirty('title'));
        $this->assertTrue($entity->isDirty('author_id'));

        $entity->clean();
        $this->assertFalse($entity->isDirty('id'));
        $this->assertFalse($entity->isDirty('title'));
        $this->assertFalse($entity->isDirty('author_id'));
    }

    /**
     * Tests the isNew method
     */
    public function testIsNew(): void
    {
        $entity = new class (['id' => 1, 'title' => 'Foo', 'author_id' => 3]) extends Entity {
            protected $id;
            protected $title;
            protected $author_id;
        };
        $this->assertTrue($entity->isNew());

        $entity->setNew(true);
        $this->assertTrue($entity->isNew());

        $entity->setNew(false);
        $this->assertFalse($entity->isNew());
    }

    /**
     * Tests the constructor when passing the markClean option
     */
    public function testConstructorWithClean(): void
    {
        $mock = Mockery::mock(Entity::class)->makePartial();
        $mock->shouldReceive('clean')->never();
        $mock->__construct();

        $entity = new class extends Entity {
            protected $id;
        };

        $mock = Mockery::mock($entity::class)->makePartial();
        $mock->shouldReceive('clean')->once();
        $mock->__construct([], ['markClean' => true]);

        $mock = Mockery::mock($entity::class)->makePartial();
        $mock->shouldReceive('clean')->once();
        $mock->__construct(['id' => 1], ['markClean' => true]);
    }

    /**
     * Tests the constructor when passing the markClean option
     */
    public function testConstructorWithMarkNew(): void
    {
        $mock = Mockery::mock(Entity::class)->makePartial();
        $mock->shouldReceive('setNew')->never();
        $mock->__construct();

        $mock = Mockery::mock(Entity::class)->makePartial();
        $mock->shouldReceive('setNew')->once();
        $mock->__construct([], ['markNew' => true]);
    }

    public function testConstructorWithDynamicField(): void
    {
        $entity = new Entity(['foo' => 'bar']);
        $this->assertSame('bar', $entity->foo);
    }

    /**
     * Test toArray method.
     */
    public function testToArray(): void
    {
        $data = ['name' => 'James', 'age' => 20, 'phones' => ['123', '457']];
        $entity = new class ($data) extends Entity {
            protected $name;
            protected $age;
            protected $phones;
        };

        $this->assertEquals($data, $entity->toArray());
    }

    public function testToArrayRecursive(): void
    {
        $data = ['id' => 1, 'name' => 'James', 'age' => 20, 'phones' => ['123', '457']];
        $user = new class ($data) extends Entity {
            protected $id;
            protected $name;
            protected $age;
            protected $phones;
            protected $comments;
            protected $profile;
        };
        $comments = [
            new class (['user_id' => 1, 'body' => 'Comment 1']) extends Entity {
            protected $user_id;
            protected $body;
            },
            new class (['user_id' => 1, 'body' => 'Comment 2']) extends Entity {
            protected $user_id;
            protected $body;
            },
        ];
        $user->comments = $comments;
        $user->profile = new class (['email' => 'mark@example.com']) extends Entity {
            protected $email;
        };

        $expected = [
            'id' => 1,
            'name' => 'James',
            'age' => 20,
            'phones' => ['123', '457'],
            'profile' => ['email' => 'mark@example.com'],
            'comments' => [
                ['user_id' => 1, 'body' => 'Comment 1'],
                ['user_id' => 1, 'body' => 'Comment 2'],
            ],
        ];
        $this->assertEquals($expected, $user->toArray());
    }

    /**
     * Tests that an entity with entities and other misc types can be properly toArray'd
     */
    public function testToArrayMixed(): void
    {
        $test = new class (['id' => 1, 'foo' => [new class (['hi' => 'test']) extends Entity {
            protected $hi;
        },
            'notentity' => 1,
        ],
        ]) extends Entity {
            protected $id;
            protected $foo;
        };
        $expected = [
            'id' => 1,
            'foo' => [
                ['hi' => 'test'],
                'notentity' => 1,
            ],
        ];
        $this->assertEquals($expected, $test->toArray());
    }

    /**
     * Test that get accessors are called when converting to arrays.
     */
    public function testToArrayWithPatchable(): void
    {
        $entity = new class extends Entity {
            protected $name {
                get => 'Mr. ' . $this->name;
            }
            protected $email;
        };
        $entity->setPatchable('*', true);
        $entity->patch(['name' => 'Mark', 'email' => 'mark@example.com']);
        $expected = ['name' => 'Mr. Mark', 'email' => 'mark@example.com'];
        $this->assertEquals($expected, $entity->toArray());
    }

    /**
     * Test that toArray respects hidden properties.
     */
    public function testToArrayHiddenProperties(): void
    {
        $data = ['secret' => 'sauce', 'name' => 'mark', 'id' => 1];
        $entity = new class ($data) extends Entity {
            protected $secret;
            protected $name;
            protected $id;
        };
        $entity->setHidden(['secret']);
        $this->assertEquals(['name' => 'mark', 'id' => 1], $entity->toArray());
    }

    /**
     * Tests setting hidden properties.
     */
    public function testSetHidden(): void
    {
        $data = ['secret' => 'sauce', 'name' => 'mark', 'id' => 1];
        $entity = new class ($data) extends Entity {
            protected $secret;
            protected $name;
            protected $id;
        };
        $entity->setHidden(['secret']);

        $result = $entity->getHidden();
        $this->assertSame(['secret'], $result);

        $entity->setHidden(['name']);

        $result = $entity->getHidden();
        $this->assertSame(['name'], $result);
    }

    /**
     * Tests setting hidden properties with merging.
     */
    public function testSetHiddenWithMerge(): void
    {
        $data = ['secret' => 'sauce', 'name' => 'mark', 'id' => 1];
        $entity = new class ($data) extends Entity {
            protected $secret;
            protected $name;
            protected $id;
        };
        $entity->setHidden(['secret'], true);

        $result = $entity->getHidden();
        $this->assertSame(['secret'], $result);

        $entity->setHidden(['name'], true);

        $result = $entity->getHidden();
        $this->assertSame(['secret', 'name'], $result);

        $entity->setHidden(['name'], true);
        $result = $entity->getHidden();
        $this->assertSame(['secret', 'name'], $result);
    }

    /**
     * Test toArray includes 'virtual' properties.
     */
    public function testToArrayVirtualProperties(): void
    {
        $entity = new class extends Entity {
            protected $name {
                get => 'Jose';
            }
            protected $email;
        };
        $entity->setPatchable('*', true);
        $entity->patch(['email' => 'mark@example.com']);

        $entity->setVirtual(['name']);
        $expected = ['name' => 'Jose', 'email' => 'mark@example.com'];
        $this->assertEquals($expected, $entity->toArray());

        $this->assertEquals(['name'], $entity->getVirtual());

        $entity->setHidden(['name']);
        $expected = ['email' => 'mark@example.com'];
        $this->assertEquals($expected, $entity->toArray());
        $this->assertEquals(['name'], $entity->getHidden());
    }

    /**
     * Tests the getVisible() method
     */
    public function testGetVisible(): void
    {
        $entity = new class extends Entity {
            protected $foo;
            protected $bar;
        };
        $entity->foo = 'foo';
        $entity->bar = 'bar';

        $expected = $entity->getVisible();
        $this->assertSame(['foo', 'bar'], $expected);
    }

    /**
     * Tests setting virtual properties with merging.
     */
    public function testSetVirtualWithMerge(): void
    {
        $data = ['virt' => 'sauce', 'name' => 'mark', 'id' => 1];
        $entity = new class ($data) extends Entity {
            protected $virt;
            protected $name;
            protected $id;
        };
        $entity->setVirtual(['virt']);

        $result = $entity->getVirtual();
        $this->assertSame(['virt'], $result);

        $entity->setVirtual(['name'], true);

        $result = $entity->getVirtual();
        $this->assertSame(['virt', 'name'], $result);

        $entity->setVirtual(['name'], true);
        $result = $entity->getVirtual();
        $this->assertSame(['virt', 'name'], $result);
    }

    /**
     * Tests error getters and setters
     */
    public function testGetErrorAndSetError(): void
    {
        $entity = new Entity();
        $this->assertEmpty($entity->getErrors());

        $entity->setError('foo', 'bar');
        $this->assertEquals(['bar'], $entity->getError('foo'));

        $expected = [
            'foo' => ['bar'],
        ];
        $result = $entity->getErrors();
        $this->assertEquals($expected, $result);

        $indexedErrors = [2 => ['foo' => 'bar']];
        $entity = new Entity();
        $entity->setError('indexes', $indexedErrors);

        $expectedIndexed = [
            'indexes' => ['2' => ['foo' => 'bar']],
        ];
        $result = $entity->getErrors();
        $this->assertEquals($expectedIndexed, $result);
    }

    /**
     * Tests reading errors from nested validator
     */
    public function testGetErrorNested(): void
    {
        $entity = new Entity();
        $entity->setError('options', ['subpages' => ['_empty' => 'required']]);

        $expected = [
            'subpages' => ['_empty' => 'required'],
        ];
        $this->assertEquals($expected, $entity->getError('options'));

        $expected = ['_empty' => 'required'];
        $this->assertEquals($expected, $entity->getError('options.subpages'));
    }

    /**
     * Tests that it is possible to get errors for nested entities
     */
    public function testErrorsDeep(): void
    {
        $user = new Entity();
        $owner = new Entity();
        $author = new class (['foo' => 'bar', 'thing' => 'baz', 'user' => $user, 'owner' => $owner]) extends Entity {
            protected $foo;
            protected $thing;
            protected $user;
            protected $owner;
            protected $multiple;
        };
        $author->setError('thing', ['this is a mistake']);
        $user->setErrors(['a' => ['error1'], 'b' => ['error2']]);
        $owner->setErrors(['c' => ['error3'], 'd' => ['error4']]);

        $expected = ['a' => ['error1'], 'b' => ['error2']];
        $this->assertEquals($expected, $author->getError('user'));

        $expected = ['c' => ['error3'], 'd' => ['error4']];
        $this->assertEquals($expected, $author->getError('owner'));

        $author->set('multiple', [$user, $owner]);
        $expected = [
            ['a' => ['error1'], 'b' => ['error2']],
            ['c' => ['error3'], 'd' => ['error4']],
        ];
        $this->assertEquals($expected, $author->getError('multiple'));

        $expected = [
            'thing' => $author->getError('thing'),
            'user' => $author->getError('user'),
            'owner' => $author->getError('owner'),
            'multiple' => $author->getError('multiple'),
        ];
        $this->assertEquals($expected, $author->getErrors());
    }

    /**
     * Tests that check if hasErrors() works
     */
    public function testHasErrors(): void
    {
        $entity = new class extends Entity {
            protected $nested;
        };
        $hasErrors = $entity->hasErrors();
        $this->assertFalse($hasErrors);

        $nestedEntity = new class extends Entity {
            protected $description;
        };
        $entity->patch(['nested' => $nestedEntity]);
        $hasErrors = $entity->hasErrors();
        $this->assertFalse($hasErrors);

        $nestedEntity->setError('description', 'oops');
        $hasErrors = $entity->hasErrors();
        $this->assertTrue($hasErrors);

        $hasErrors = $entity->hasErrors(false);
        $this->assertFalse($hasErrors);

        $entity->clean();
        $hasErrors = $entity->hasErrors();
        $this->assertTrue($hasErrors);
        $hasErrors = $entity->hasErrors(false);
        $this->assertFalse($hasErrors);

        $nestedEntity->clean();
        $hasErrors = $entity->hasErrors();
        $this->assertFalse($hasErrors);

        $entity->setError('foo', []);
        $this->assertFalse($entity->hasErrors());
    }

    /**
     * Test that errors can be read with a path.
     */
    public function testErrorPathReading(): void
    {
        $assoc = new Entity();
        $assoc2 = new Entity();
        $entity = new class (['field' => 'value', 'one' => $assoc, 'many' => [$assoc2]]) extends Entity {
            protected $field;
            protected $one;
            protected $many;
        };
        $entity->setError('wrong', 'Bad stuff');
        $assoc->setError('nope', 'Terrible things');
        $assoc2->setError('nope', 'Terrible things');

        $this->assertEquals(['Bad stuff'], $entity->getError('wrong'));
        $this->assertEquals(['Terrible things'], $entity->getError('many.0.nope'));
        $this->assertEquals(['Terrible things'], $entity->getError('one.nope'));
        $this->assertEquals(['nope' => ['Terrible things']], $entity->getError('one'));
        $this->assertEquals([0 => ['nope' => ['Terrible things']]], $entity->getError('many'));
        $this->assertEquals(['nope' => ['Terrible things']], $entity->getError('many.0'));

        $this->assertEquals([], $entity->getError('many.0.mistake'));
        $this->assertEquals([], $entity->getError('one.mistake'));
        $this->assertEquals([], $entity->getError('one.1.mistake'));
        $this->assertEquals([], $entity->getError('many.1.nope'));
    }

    /**
     * Tests that changing the value of a property will remove errors
     * stored for it
     */
    public function testDirtyRemovesError(): void
    {
        $entity = new class (['a' => 'b']) extends Entity {
            protected $a;
        };
        $entity->setError('a', 'is not good');
        $entity->set('a', 'c');
        $this->assertEmpty($entity->getError('a'));

        $entity->setError('a', 'is not good');
        $entity->setDirty('a', true);
        $this->assertEmpty($entity->getError('a'));
    }

    /**
     * Tests that marking an entity as clean will remove errors too
     */
    public function testCleanRemovesErrors(): void
    {
        $entity = new class (['a' => 'b']) extends Entity {
            protected $a;
        };
        $entity->setError('a', 'is not good');
        $entity->clean();
        $this->assertEmpty($entity->getErrors());
    }

    /**
     * Tests getPatchable() method
     */
    public function testGetPatchable(): void
    {
        $entity = new Entity();
        $entity->setPatchable('*', false);
        $entity->setPatchable('bar', true);

        $accessible = $entity->getPatchable();
        $expected = [
            '*' => false,
            'bar' => true,
        ];
        $this->assertSame($expected, $accessible);
    }

    /**
     * Tests isPatchable() and setPatchable() methods
     */
    public function testIsPatchable(): void
    {
        $entity = new Entity();
        $entity->setPatchable('*', false);
        $this->assertFalse($entity->isPatchable('foo'));
        $this->assertFalse($entity->isPatchable('bar'));

        $this->assertSame($entity, $entity->setPatchable('foo', true));
        $this->assertTrue($entity->isPatchable('foo'));
        $this->assertFalse($entity->isPatchable('bar'));

        $this->assertSame($entity, $entity->setPatchable('bar', true));
        $this->assertTrue($entity->isPatchable('foo'));
        $this->assertTrue($entity->isPatchable('bar'));

        $this->assertSame($entity, $entity->setPatchable('foo', false));
        $this->assertFalse($entity->isPatchable('foo'));
        $this->assertTrue($entity->isPatchable('bar'));

        $this->assertSame($entity, $entity->setPatchable('bar', false));
        $this->assertFalse($entity->isPatchable('foo'));
        $this->assertFalse($entity->isPatchable('bar'));
    }

    /**
     * Tests that an array can be used to set
     */
    public function testPatchableAsArray(): void
    {
        $entity = new Entity();
        $entity->setPatchable(['foo', 'bar', 'baz'], true);
        $this->assertTrue($entity->isPatchable('foo'));
        $this->assertTrue($entity->isPatchable('bar'));
        $this->assertTrue($entity->isPatchable('baz'));

        $entity->setPatchable('foo', false);
        $this->assertFalse($entity->isPatchable('foo'));
        $this->assertTrue($entity->isPatchable('bar'));
        $this->assertTrue($entity->isPatchable('baz'));

        $entity->setPatchable(['foo', 'bar', 'baz'], false);
        $this->assertFalse($entity->isPatchable('foo'));
        $this->assertFalse($entity->isPatchable('bar'));
        $this->assertFalse($entity->isPatchable('baz'));
    }

    /**
     * Tests that a wildcard can be used for setting accessible properties
     */
    public function testPatchableWildcard(): void
    {
        $entity = new Entity();
        $entity->setPatchable(['foo', 'bar', 'baz'], true);
        $this->assertTrue($entity->isPatchable('foo'));
        $this->assertTrue($entity->isPatchable('bar'));
        $this->assertTrue($entity->isPatchable('baz'));

        $entity->setPatchable('*', false);
        $this->assertFalse($entity->isPatchable('foo'));
        $this->assertFalse($entity->isPatchable('bar'));
        $this->assertFalse($entity->isPatchable('baz'));
        $this->assertFalse($entity->isPatchable('newOne'));

        $entity->setPatchable('*', true);
        $this->assertTrue($entity->isPatchable('foo'));
        $this->assertTrue($entity->isPatchable('bar'));
        $this->assertTrue($entity->isPatchable('baz'));
        $this->assertTrue($entity->isPatchable('newOne2'));
    }

    /**
     * Tests that only accessible properties can be set
     */
    public function testSetWithPatchable(): void
    {
        $entity = new class (['foo' => 1, 'bar' => 2]) extends Entity {
            protected $foo;
            protected $bar;
        };
        $options = ['guard' => GuardMode::Silent];
        $entity->setPatchable('*', false);
        $entity->setPatchable('foo', true);
        $entity->set('bar', 3, $options);
        $entity->set('foo', 4, $options);
        $this->assertSame(2, $entity->get('bar'));
        $this->assertSame(4, $entity->get('foo'));

        $entity->setPatchable('bar', true);
        $entity->set('bar', 3, $options);
        $this->assertSame(3, $entity->get('bar'));
    }

    /**
     * Tests that only accessible properties can be set
     */
    public function testSetWithPatchableWithArray(): void
    {
        $entity = new class (['foo' => 1, 'bar' => 2]) extends Entity {
            protected $foo;
            protected $bar;
        };
        $options = ['guard' => GuardMode::Silent];
        $entity->setPatchable('*', false);
        $entity->setPatchable('foo', true);
        $entity->patch(['bar' => 3, 'foo' => 4], $options);
        $this->assertSame(2, $entity->get('bar'));
        $this->assertSame(4, $entity->get('foo'));

        $entity->setPatchable('bar', true);
        $entity->patch(['bar' => 3, 'foo' => 5], $options);
        $this->assertSame(3, $entity->get('bar'));
        $this->assertSame(5, $entity->get('foo'));
    }

    /**
     * Test that accessible() and single property setting works.
     */
    public function testSetWithPatchableSingleProperty(): void
    {
        $entity = new class (['foo' => 1, 'bar' => 2]) extends Entity {
            protected $foo;
            protected $bar;
            protected $title;
            protected $body;
        };
        $entity->setPatchable('*', false);
        $entity->setPatchable('title', true);

        $entity->patch(['title' => 'test', 'body' => 'Nope']);
        $this->assertSame('test', $entity->title);
        $this->assertNull($entity->body);

        $entity->body = 'Yep';
        $this->assertSame('Yep', $entity->body, 'Single set should bypass guards.');

        $entity->set('body', 'Yes');
        $this->assertSame('Yes', $entity->body, 'Single set should bypass guards.');
    }

    public function testDebugInfo(): void
    {
        $entity = new class (['foo' => 'bar'], ['markClean' => true]) extends Entity {
            protected $foo;
            protected $somethingElse;
            protected $baz {
                get => 'baz';
            }
        };
        $entity->somethingElse = 'value';
        $entity->setPatchable('id', false);
        $entity->setPatchable('name', true);
        $entity->setVirtual(['baz']);
        $entity->setDirty('foo', true);
        $entity->setError('foo', ['An error']);
        $entity->setInvalidField('foo', 'a value');
        $entity->setSource('foos');
        $result = $entity->__debugInfo();
        $expected = [
            'foo' => 'bar',
            'somethingElse' => 'value',
            'baz' => 'baz',
            '[new]' => true,
            '[patchable]' => ['*' => true, 'id' => false, 'name' => true],
            '[dirty]' => ['somethingElse' => true, 'foo' => true],
            '[original]' => [],
            '[originalFields]' => ['foo'],
            '[virtual]' => ['baz'],
            '[hasErrors]' => true,
            '[errors]' => ['foo' => ['An error']],
            '[invalid]' => ['foo' => 'a value'],
            '[repository]' => 'foos',
        ];
        $this->assertSame($expected, $result);
    }

    /**
     * Test the source getter
     */
    public function testGetAndSetSource(): void
    {
        $entity = new Entity();
        $this->assertSame('', $entity->getSource());
        $entity->setSource('foos');
        $this->assertSame('foos', $entity->getSource());
    }

    /**
     * Provides empty values
     */
    public function emptyNamesProvider(): array
    {
        return [[''], [null]];
    }

    /**
     * Tests that trying to get an empty property name throws exception
     */
    public function testEmptyProperties(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $entity = new Entity();
        $entity->get('');
    }

    /**
     * Provides empty values
     */
    public function testIsDirtyFromClone(): void
    {
        $entity = new class (['a' => 1, 'b' => 2], ['markNew' => false, 'markClean' => true], ) extends Entity {
            protected $a;
            protected $b;
        };

        $this->assertFalse($entity->isNew());
        $this->assertFalse($entity->isDirty());

        $cloned = clone $entity;
        $cloned->setNew(true);

        $this->assertTrue($cloned->isDirty());
        $this->assertTrue($cloned->isDirty('a'));
        $this->assertTrue($cloned->isDirty('b'));
    }

    /**
     * Tests getInvalid and setInvalid
     */
    public function testGetSetInvalid(): void
    {
        $entity = new Entity();
        $return = $entity->setInvalid([
            'title' => 'albert',
            'body' => 'einstein',
        ]);
        $this->assertSame($entity, $return);
        $this->assertSame([
            'title' => 'albert',
            'body' => 'einstein',
        ], $entity->getInvalid());

        $set = $entity->setInvalid([
            'title' => 'nikola',
            'body' => 'tesla',
        ]);
        $this->assertSame([
            'title' => 'albert',
            'body' => 'einstein',
        ], $set->getInvalid());

        $overwrite = $entity->setInvalid([
            'title' => 'nikola',
            'body' => 'tesla',
        ], true);
        $this->assertSame($entity, $overwrite);
        $this->assertSame([
            'title' => 'nikola',
            'body' => 'tesla',
        ], $entity->getInvalid());
    }

    /**
     * Tests getInvalidField
     */
    public function testGetSetInvalidField(): void
    {
        $entity = new Entity();
        $return = $entity->setInvalidField('title', 'albert');
        $this->assertSame($entity, $return);
        $this->assertSame('albert', $entity->getInvalidField('title'));

        $overwrite = $entity->setInvalidField('title', 'nikola');
        $this->assertSame($entity, $overwrite);
        $this->assertSame('nikola', $entity->getInvalidField('title'));
    }

    public function testGetInvalidFieldNull(): void
    {
        $entity = new Entity();
        $this->assertNull($entity->getInvalidField('foo'));
    }

    /**
     * Test hasValue()
     */
    public function testHasValue(): void
    {
        $entity = new class (['array' => ['foo' => 'bar'], 'emptyArray' => [], 'object' => new stdClass(), 'string' => 'string', 'stringZero' => '0', 'emptyString' => '', 'intZero' => 0, 'intNotZero' => 1, 'floatZero' => 0.0, 'floatNonZero' => 1.5, 'null' => null, 'true' => true, 'false' => false]) extends Entity {
            protected $array;
            protected $emptyArray;
            protected $object;
            protected $string;
            protected $stringZero;
            protected $emptyString;
            protected $intZero;
            protected $intNotZero;
            protected $floatZero;
            protected $floatNonZero;
            protected $null;
        };

        $this->assertTrue($entity->hasValue('array'));
        $this->assertFalse($entity->hasValue('emptyArray'));
        $this->assertTrue($entity->hasValue('object'));
        $this->assertTrue($entity->hasValue('string'));
        $this->assertTrue($entity->hasValue('stringZero'));
        $this->assertFalse($entity->hasValue('emptyString'));
        $this->assertTrue($entity->hasValue('intZero'));
        $this->assertTrue($entity->hasValue('intNotZero'));
        $this->assertTrue($entity->hasValue('floatZero'));
        $this->assertTrue($entity->hasValue('floatNonZero'));
        $this->assertFalse($entity->hasValue('null'));
        $this->assertTrue($entity->hasValue('true'));
        $this->assertTrue($entity->hasValue('false'));
    }

    /**
     * Test isOriginalField()
     */
    public function testIsOriginalField(): void
    {
        $entity = new class (['foo' => null]) extends Entity {
            protected $foo;
        };
        $return = $entity->isOriginalField('foo');
        $this->assertTrue($return);

        $entity = new class extends Entity {
            protected $foo;
        };
        $entity->set('foo', null);
        $return = $entity->isOriginalField('foo');
        $this->assertFalse($return);

        $return = $entity->isOriginalField('bar');
        $this->assertFalse($return);
    }

    /**
     * Test getOriginalFields()
     */
    public function testGetOriginalFields(): void
    {
        $entity = new class (['foo' => 'foo', 'bar' => 'bar']) extends Entity {
            protected $foo;
            protected $bar;
            protected $baz;
        };
        $entity->set('baz', 'baz');
        $return = $entity->getOriginalFields();
        $this->assertEquals(['foo', 'bar'], $return);

        $entity = new class extends Entity {
            protected $foo;
            protected $bar;
            protected $baz;
        };
        $entity->set('foo', 'foo');
        $entity->set('bar', 'bar');
        $entity->set('baz', 'baz');
        $return = $entity->getOriginalFields();
        $this->assertEquals([], $return);
    }

    /**
     * Test setOriginalField() inside EntityInterface::setDirty()
     */
    public function testSetOriginalFieldInSetDirty(): void
    {
        $entity = new class extends Entity {
            protected $foo;
        };
        $entity->set('foo', 'bar');

        $return = $entity->isOriginalField('foo');
        $this->assertFalse($return);

        $entity->setDirty('foo', false);

        $return = $entity->isOriginalField('foo');
        $this->assertTrue($return);
    }

    /**
     * Test setOriginalField() inside EntityInterface::clean()
     */
    public function testSetOriginalFieldInClean(): void
    {
        $entity = new class extends Entity {
            protected $foo;
        };
        $entity->set('foo', 'bar');

        $return = $entity->isOriginalField('foo');
        $this->assertFalse($return);

        $entity->clean();

        $return = $entity->isOriginalField('foo');
        $this->assertTrue($return);
    }

    /**
     * Test infinite recursion in getErrors and hasErrors
     * See https://github.com/cakephp/cakephp/issues/17318
     */
    public function testGetErrorsRecursionError(): void
    {
        $entity = new class extends Entity {
            protected $child;
        };
        $secondEntity = new class extends Entity {
            protected $parent;
        };

        $entity->set('child', $secondEntity);
        $secondEntity->set('parent', $entity);

        $expectedErrors = ['name' => ['_required' => 'Must be present.']];
        $secondEntity->setErrors($expectedErrors);

        $this->assertEquals(['child' => $expectedErrors], $entity->getErrors());
    }

    /**
     * Test infinite recursion in getErrors and hasErrors
     * See https://github.com/cakephp/cakephp/issues/17318
     */
    public function testHasErrorsRecursionError(): void
    {
        $entity = new class extends Entity {
            protected $child;
        };
        $secondEntity = new class extends Entity {
            protected $parent;
        };

        $entity->set('child', $secondEntity);
        $secondEntity->set('parent', $entity);

        $this->assertFalse($entity->hasErrors());
    }

    /**
     * Keep the reserved names in sync with the properties declared in the trait.
     */
    public function testRestrictedPropertiesMatchesTraitProperties(): void
    {
        $reflectedTrait = new ReflectionClass(EntityTrait::class);
        $properties = [];
        foreach ($reflectedTrait->getProperties() as $property) {
            $properties[$property->getName()] = true;
        }

        $restrictedProperties = EntityMetadata::RESTRICTED_PROPERTIES;

        ksort($properties);
        ksort($restrictedProperties);

        $this->assertSame($properties, $restrictedProperties);
    }

    /**
     * Only concrete fields resolve to reflection properties.
     */
    public function testGetConcreteProperty(): void
    {
        $entity = new class extends Entity {
            protected int $id;
            protected string $title;
        };

        $this->assertInstanceOf(ReflectionProperty::class, EntityMetadata::getProperty($entity::class, 'id'));
        $this->assertInstanceOf(ReflectionProperty::class, EntityMetadata::getProperty($entity::class, 'title'));
        $this->assertFalse(EntityMetadata::getProperty($entity::class, 'nonexistent'));
        // Restricted properties should return false
        $this->assertFalse(EntityMetadata::getProperty($entity::class, 'entityState'));
        $this->assertFalse(EntityMetadata::getProperty($entity::class, 'dynamicFields'));
    }

    /**
     * Tests setRawValue bypasses property hooks
     */
    public function testSetRawValueBypassesHooks(): void
    {
        $entity = new class extends Entity {
            protected string $title {
                set(string $value) {
                    $this->title = strtolower($value);
                }
            }
        };

        // Via set() (hooks fire)
        $entity->set('title', 'HELLO');
        $this->assertSame('hello', $entity->title);

        // Via raw value (hooks bypassed) - simulate hydration
        $ref = new ReflectionClass($entity);
        $method = $ref->getMethod('setRawValue');
        $method->invoke($entity, 'title', 'WORLD');
        $this->assertSame('WORLD', $entity->title);
    }

    /**
     * Tests getRawValue bypasses property get hooks
     */
    public function testGetRawValueBypassesGetHooks(): void
    {
        $entity = new class extends Entity {
            protected string $title {
                get => strtoupper($this->title);
            }
        };

        // Set raw value first
        $ref = new ReflectionClass($entity);
        $setMethod = $ref->getMethod('setRawValue');
        $setMethod->invoke($entity, 'title', 'hello');

        // get() goes through hooks
        $this->assertSame('HELLO', $entity->get('title'));

        // getRawValue() bypasses hooks
        $getMethod = $ref->getMethod('getRawValue');
        $this->assertSame('hello', $getMethod->invoke($entity, 'title'));
    }

    public function testDynamicHydrationPreservesDefaultsAndCopiesValues(): void
    {
        $title = 'First';
        $entity = new class (
            ['title' => &$title, 'entityState' => 'column'],
            ['markClean' => true, 'markNew' => false, 'useSetters' => false],
        ) extends Entity {
            protected array $dynamicFields = ['status' => 'draft'];
        };

        $this->assertSame('First', $entity->get('title'));
        $this->assertSame('draft', $entity->get('status'));
        $this->assertSame('column', $entity->get('entityState'));
        $this->assertSame(['title', 'entityState'], $entity->getOriginalFields());
        $this->assertFalse($entity->isNew());
        $this->assertFalse($entity->isDirty());

        $entity->set('title', 'Changed');
        $this->assertSame('First', $title);
    }

    public function testHydrationWithDifferentFieldsOnSuccessiveRows(): void
    {
        $options = ['markClean' => true, 'useSetters' => false];
        $first = new class (['count' => 1], $options) extends Entity {
            public protected(set) string $title;
        };
        $class = $first::class;
        $second = new $class(['title' => 'Article', 'count' => 2], $options);

        $this->assertSame('Article', $second->title);
        $this->assertSame(2, $second->get('count'));
        $second->set('title', 'Updated');
        $this->assertSame('Article', $second->getOriginal('title'));
    }

    public function testHydrationAndSingleFieldLookupsAgree(): void
    {
        $class = UserWithProps::class;
        Entity::clearReflectionCache();
        $this->assertNotFalse(EntityMetadata::getProperty($class, 'name'));
        $this->assertFalse(EntityMetadata::getProperty($class, 'missing'));

        $entity = new UserWithProps(['id' => 42, 'name' => 'Ada'], ['markClean' => true, 'useSetters' => false]);
        $this->assertSame(42, $entity->get('id'));
        $this->assertSame('Ada', $entity->get('name'));
        $fields = EntityMetadata::$hydrationProperties[$class];
        $this->assertSame($fields['id'], EntityMetadata::getProperty($class, 'id'));
        $this->assertFalse(EntityMetadata::getProperty($class, 'dynamicFields'));
        $this->assertFalse(EntityMetadata::getProperty($class, 'missing'));

        Entity::clearReflectionCache();
        $this->assertArrayNotHasKey($class, EntityMetadata::$hydrationProperties);
        $this->assertNotFalse(EntityMetadata::getProperty($class, 'id'));
    }

    public function testHydrationWithPreviouslyIndexedAttributes(): void
    {
        $entity = new class extends ProtectedUser {
            protected string $name;
        };
        $class = $entity::class;
        $properties = PropertyMetadataFactory::forClass($class);
        $user = new $class(
            ['name' => 'Ada', 'internalCode' => 'secret'],
            ['markClean' => true, 'useSetters' => false],
        );
        $this->assertSame($properties['name'][0], EntityMetadata::getProperty($class, 'name'));
        $this->assertFalse(EntityMetadata::getProperty($class, 'internalCode'));
        $this->assertSame('secret', $user->get('internalCode'));
        $this->assertSame(['name' => 'Ada'], $user->toArray());
    }

    /**
     * Tests that ORM-style hydration (useSetters=false) bypasses property hooks
     */
    public function testHydrationBypassesPropertyHooks(): void
    {
        $entity = new class (['title' => 'HELLO'], [
            'useSetters' => false,
            'markClean' => true,
            'markNew' => false,
        ]) extends Entity {
            protected string $title {
                set(string $value) {
                    $this->title = strtolower($value);
                }
            }
        };

        // Value should NOT have been lowercased during hydration
        $this->assertSame('HELLO', $entity->title);
        $this->assertFalse($entity->isDirty('title'));

        // Application writes should trigger hooks
        $entity->title = 'WORLD';
        $this->assertSame('world', $entity->title);
        $this->assertTrue($entity->isDirty('title'));
    }

    /**
     * Tests that useSetters=true (default) fires property hooks
     */
    public function testConstructorWithSettersFiresHooks(): void
    {
        $entity = new class (['title' => 'HELLO'], [
            'useSetters' => true,
        ]) extends Entity {
            protected string $title {
                set(string $value) {
                    $this->title = strtolower($value);
                }
            }
        };

        // Hook should have fired
        $this->assertSame('hello', $entity->title);
    }

    /**
     * Tests isModified with property hooks uses raw values
     */
    public function testIsModifiedUsesRawValues(): void
    {
        $entity = new class extends Entity {
            protected string $title {
                get => strtoupper($this->title);
            }
        };

        $entity->set('title', 'hello', ['asOriginal' => true]);
        $entity->clean();

        // Setting same raw value should not mark as dirty
        $entity->set('title', 'hello');
        $this->assertFalse($entity->isDirty('title'));

        // Setting different value should mark as dirty
        $entity->set('title', 'world');
        $this->assertTrue($entity->isDirty('title'));
    }

    /**
     * Tests combined get/set hooks work correctly
     */
    public function testCombinedHooks(): void
    {
        $entity = new class extends Entity {
            protected string $email {
                get => $this->email;
                set(string $value) {
                    $this->email = strtolower(trim($value));
                }
            }
        };

        $entity->set('email', '  FOO@BAR.COM  ');
        $this->assertSame('foo@bar.com', $entity->email);
        $this->assertSame('foo@bar.com', $entity->get('email'));
    }

    /**
     * Tests virtual computed property via get hook
     */
    public function testVirtualPropertyGetHook(): void
    {
        $entity = new class (['title' => 'Hello', 'author_name' => 'World'], [
            'useSetters' => false,
        ]) extends Entity {
            protected string $title;
            protected string $author_name;

            protected string $full_title {
                get => $this->title . ' by ' . $this->author_name;
            }
        };

        $entity->setVirtual(['full_title']);
        $this->assertSame('Hello by World', $entity->get('full_title'));
    }

    /**
     * Tests clearReflectionCache works
     */
    public function testClearReflectionCache(): void
    {
        $entity = new class extends Entity {
            protected string $title;
        };

        // Access a property to populate cache
        $entity->set('title', 'hello');

        // Clear should not cause errors
        $entity::clearReflectionCache();

        // Should still work after clearing
        $entity->set('title', 'world');
        $this->assertSame('world', $entity->title);
    }

    /**
     * Tests dynamic fields work with getRawValue/setRawValue
     */
    public function testRawValueWithDynamicFields(): void
    {
        $entity = new class extends Entity {
            protected int $id;
        };

        $ref = new ReflectionClass($entity);
        $setMethod = $ref->getMethod('setRawValue');
        $getMethod = $ref->getMethod('getRawValue');

        // Dynamic field (no property)
        $setMethod->invoke($entity, 'dynamic_field', 'value');
        $this->assertSame('value', $getMethod->invoke($entity, 'dynamic_field'));
    }

    /**
     * Tests getOriginalValues uses raw values (bypasses get hooks)
     */
    public function testGetOriginalValuesBypassesGetHooks(): void
    {
        $entity = new class extends Entity {
            protected string $title {
                get => strtoupper($this->title);
            }
        };

        $entity->set('title', 'hello', ['asOriginal' => true]);
        $entity->clean();

        $originals = $entity->getOriginalValues();
        // Should return raw value, not hooked value
        $this->assertSame('hello', $originals['title']);
    }

    /**
     * Subclasses can access the state even when a field has the same name.
     */
    public function testEntityStateIsRestricted(): void
    {
        $entity = new class (['id' => 1]) extends Entity {
            public function usesSharedState(): bool
            {
                return $this->entityState === $this->getEntityState();
            }
        };
        $this->assertFalse($entity->has('entityState'));
        $this->assertNull($entity->get('entityState'));
        $entity->set('entityState', 'data');
        $this->assertSame('data', $entity->get('entityState'));
        $this->assertTrue($entity->usesSharedState());
        $entity->unset('entityState');
        $this->assertSame(['id'], $entity->getDirty());
    }

    /**
     * Hydration and patching can use former internal names without overwriting bookkeeping.
     */
    public function testConcreteFieldsCanUseStateAndCacheNames(): void
    {
        $fields = [
            'new' => true,
            'dirty' => false,
            'original' => 'Before',
            'originalFields' => 10,
            'errors' => 2,
            'invalid' => false,
            'registryAlias' => 'other',
            'hasBeenVisited' => true,
            'accessors' => 'read',
            'reflectionCache' => 'cached',
            'restrictedProperties' => 'column',
        ];
        $options = ['source' => 'Articles', 'markClean' => true, 'markNew' => false, 'useSetters' => false];
        $entity = new class ($fields, $options) extends Entity {
            public protected(set) bool $new;
            public protected(set) bool $dirty;
            public protected(set) string $original;
            public protected(set) int $originalFields;
            public protected(set) int $errors;
            public protected(set) bool $invalid;
            public protected(set) string $registryAlias;
            public protected(set) bool $hasBeenVisited;
            public protected(set) string $accessors;
            public protected(set) string $reflectionCache;
            public protected(set) string $restrictedProperties;
        };

        $this->assertSame($fields, $entity->toArray());
        $this->assertSame(array_keys($fields), $entity->getOriginalFields());
        $this->assertFalse($entity->isNew());
        $this->assertTrue($entity->new);
        $this->assertSame('Articles', $entity->getSource());
        $this->assertFalse($entity->isDirty());

        $entity->patch(['original' => 'After', 'errors' => 3]);
        $entity->setError('errors', 'Invalid');
        $entity->setInvalidField('errors', -1);
        $this->assertSame('After', $entity->original);
        $this->assertSame('Before', $entity->getOriginal('original'));
        $this->assertSame(['original', 'errors'], $entity->getDirty());
        $this->assertSame(3, $entity->errors);
        $this->assertSame(['errors' => ['Invalid']], $entity->getErrors());
        $this->assertSame(-1, $entity->getInvalidField('errors'));
        $this->assertSame('cached', $entity->reflectionCache);
        $this->assertSame('column', $entity->restrictedProperties);
        $this->assertSame('read', $entity->accessors);
    }

    /**
     * Direct trait users can reuse an existing property index without building it for a single field.
     */
    public function testSharedDeclarationsAndTraitState(): void
    {
        $entity = new class extends PropertyMetadataParent implements EntityInterface {
            use EntityTrait;

            protected int $id;
        };
        $entity->set('id', 1);
        $id = EntityMetadata::getProperty($entity::class, 'id');
        $this->assertNotFalse($id);
        $this->assertSame('id', $id->getName());
        $this->assertNull(PropertyMetadataFactory::cachedForClass($entity::class));
        $properties = PropertyMetadataFactory::forClass($entity::class);
        $this->assertSame($id, EntityMetadata::getProperty($entity::class, 'id'));
        $this->assertSame($properties['title'][0], EntityMetadata::getProperty($entity::class, 'title'));
        $this->assertFalse(EntityMetadata::getProperty($entity::class, 'reference'));
        $this->assertFalse(EntityMetadata::getProperty($entity::class, 'shared'));
        $this->assertFalse(EntityMetadata::getProperty($entity::class, 'entityState'));
        $this->assertFalse(EntityMetadata::getProperty($entity::class, 'missing'));

        $entity::clearReflectionCache();
        $this->assertSame($properties['id'][0], EntityMetadata::getProperty($entity::class, 'id'));

        $copy = clone $entity;
        $copy->clean();
        $this->assertTrue($entity->isDirty('id'));
    }

    /**
     * Tests that restricted properties cannot be get, set, checked, or unset
     * via entity methods.
     */
    public function testRestrictedPropertiesCannotBeAccessedViaEntityMethods(): void
    {
        $entity = new class (['id' => 1, 'title' => 'test']) extends Entity {
            protected int $id;
            protected string $title;
        };

        foreach (['accessors', 'dirty', 'entityState', 'patchable'] as $name) {
            $this->assertNull($entity->get($name), "get('{$name}') should return null");
            $this->assertFalse($entity->has($name), "has('{$name}') should return false");
            $this->assertFalse($entity->isDirty($name), "isDirty('{$name}') should return false");
            $this->assertNull($entity->extract([$name])[$name], "extract(['{$name}']) should return null");
        }
    }

    /**
     * Formerly reserved names remain usable as dynamic fields.
     */
    public function testSetRestrictedPropertyNameDoesNotCorruptState(): void
    {
        $entity = new class (['id' => 1, 'title' => 'test']) extends Entity {
            protected int $id;
            protected string $title;
        };

        $entity->set('dirty', 'some value');
        $this->assertSame('some value', $entity->get('dirty'));
        $this->assertTrue($entity->isDirty('dirty'));
        $this->assertTrue($entity->isDirty('id'));

        $entity->set('errors', 'some error data');
        $this->assertSame('some error data', $entity->get('errors'));
        $this->assertSame([], $entity->getErrors());

        $entity->set('new', false);
        $this->assertTrue($entity->isNew());
        $this->assertFalse($entity->get('new'));
    }

    /**
     * Unsetting a field named dirty leaves the other dirty flags intact.
     */
    public function testUnsetRestrictedPropertyNameDoesNotCorruptState(): void
    {
        $entity = new class (['id' => 1]) extends Entity {
            protected int $id;
        };

        $entity->set('dirty', 'value');
        $this->assertTrue($entity->has('dirty'));

        $entity->unset('dirty');
        $this->assertFalse($entity->has('dirty'));

        // Internal dirty tracking still works
        $this->assertTrue($entity->isDirty('id'));

        // Unsetting 'errors' when it was never set as a field should be harmless
        $entity->unset('errors');
        $this->assertSame([], $entity->getErrors());
    }
}
