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
 * @since         4.0.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Database;

use Cake\Database\Driver;
use Cake\Database\Type\DateTimeType;
use Cake\Database\Type\EnumType;
use Cake\Database\Type\JsonType;
use Cake\Database\Type\StringType;
use Cake\Database\TypeFactory;
use Cake\Database\TypeInterface;
use Cake\TestSuite\TestCase;
use PDO;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use TestApp\Database\Type\BarType;
use TestApp\Database\Type\FooType;
use TestApp\Model\Enum\ArticleStatus;

/**
 * Tests TypeFactory class
 */
#[AllowMockObjectsWithoutExpectations]
class TypeFactoryTest extends TestCase
{
    /**
     * Original type map
     *
     * @var array<string, class-string<\Cake\Database\TypeInterface>>
     */
    protected $originalMap = [];

    /**
     * Backup original Type class state
     */
    protected function setUp(): void
    {
        $this->originalMap = TypeFactory::getMap();
        parent::setUp();
    }

    /**
     * Restores Type class state
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        TypeFactory::setMap($this->originalMap);
    }

    /**
     * Tests Type class is able to instantiate basic types
     */
    #[DataProvider('basicTypesProvider')]
    public function testBuildBasicTypes(string $name): void
    {
        $type = TypeFactory::build($name);
        $this->assertInstanceOf(TypeInterface::class, $type);
        $this->assertSame($name, $type->getName());
        $this->assertSame($name, $type->getBaseType());
    }

    /**
     * provides a basics type list to be used as data provided for a test
     */
    public static function basicTypesProvider(): array
    {
        return [
            ['biginteger'],
            ['binary'],
            ['boolean'],
            ['cidr'],
            ['date'],
            ['datetime'],
            ['datetimefractional'],
            ['decimal'],
            ['float'],
            ['geography'],
            ['geometry'],
            ['inet'],
            ['integer'],
            ['macaddr'],
            ['nativeuuid'],
            ['point'],
            ['smallinteger'],
            ['string'],
            ['text'],
            ['time'],
            ['tinyinteger'],
            ['uuid'],
            ['year'],
        ];
    }

    /**
     * Tests trying to build an unknown type throws exception
     */
    public function testBuildUnknownType(): void
    {
        $type = TypeFactory::build('foo');
        $this->assertSame('foo', $type->getName());
        $this->assertSame('foo', $type->getBaseType());
        $this->assertInstanceOf(StringType::class, $type);
    }

    /**
     * Tests that once a type with a name is instantiated, the reference is kept
     * for future use
     */
    public function testInstanceRecycling(): void
    {
        $type = TypeFactory::build('integer');
        $this->assertSame($type, TypeFactory::build('integer'));
    }

    /**
     * Tests new types can be registered and built
     */
    public function testMapAndBuild(): void
    {
        $map = TypeFactory::getMap();
        $this->assertNotEmpty($map);
        $this->assertArrayNotHasKey('foo', $map);

        $fooType = FooType::class;
        TypeFactory::map('foo', $fooType);
        $map = TypeFactory::getMap();
        $this->assertSame($fooType, $map['foo']);
        $this->assertSame($fooType, TypeFactory::getMapped('foo'));

        TypeFactory::map('foo2', $fooType);
        $map = TypeFactory::getMap();
        $this->assertSame($fooType, $map['foo2']);
        $this->assertSame($fooType, TypeFactory::getMapped('foo2'));

        $type = TypeFactory::build('foo2');
        $this->assertInstanceOf($fooType, $type);
    }

    /**
     * Tests new types set with set() are not returned by getMap()
     * as the constructor of a Type could be arbitrary.
     */
    public function testSetAndGetMap(): void
    {
        $types = TypeFactory::buildAll();
        $this->assertArrayNotHasKey('foo', $types);

        TypeFactory::set('foo', new FooType());
        $this->assertNull(TypeFactory::getMapped('foo'));

        $result = TypeFactory::build('foo');
        $this->assertInstanceOf(FooType::class, $result);
    }

    /**
     * Tests new types set with set() are returned by buildAll()
     */
    public function testSetAndBuild(): void
    {
        $types = TypeFactory::buildAll();
        $this->assertArrayNotHasKey('foo', $types);

        TypeFactory::set('foo', new FooType());
        $types = TypeFactory::buildAll();
        $this->assertArrayHasKey('foo', $types);
    }

    /**
     * Tests overwriting type map works for building
     */
    public function testReMapAndBuild(): void
    {
        $fooType = FooType::class;
        TypeFactory::map('foo', $fooType);
        $type = TypeFactory::build('foo');
        $this->assertInstanceOf($fooType, $type);

        $barType = BarType::class;
        TypeFactory::map('foo', $barType);
        $type = TypeFactory::build('foo');
        $this->assertInstanceOf($barType, $type);
    }

    /**
     * Tests clear function in conjunction with map
     */
    public function testClear(): void
    {
        $map = TypeFactory::getMap();
        $this->assertNotEmpty($map);

        $type = TypeFactory::build('float');
        TypeFactory::clear();

        $this->assertEmpty(TypeFactory::getMap());
        TypeFactory::setMap($map);
        $newMap = TypeFactory::getMap();

        $this->assertEquals(array_keys($map), array_keys($newMap));
        $this->assertSame($map['integer'], $newMap['integer']);
        $this->assertEquals($type, TypeFactory::build('float'));
    }

    /**
     * Tests bigintegers from database are converted correctly to PHP
     */
    public function testBigintegerToPHP(): void
    {
        $this->skipIf(
            PHP_INT_SIZE === 4,
            'This test requires a php version compiled for 64 bits',
        );
        $type = TypeFactory::build('biginteger');
        $integer = time() * time();
        $driver = $this->createStub(Driver::class);
        $this->assertSame($integer, $type->toPHP($integer, $driver));
        $this->assertSame($integer, $type->toPHP('' . $integer, $driver));
        $this->assertSame(3, $type->toPHP(3.57, $driver));
    }

    /**
     * Tests bigintegers from PHP are converted correctly to statement value
     */
    public function testBigintegerToStatement(): void
    {
        $type = TypeFactory::build('biginteger');
        $integer = time() * time();
        $driver = $this->createStub(Driver::class);
        $this->assertSame(PDO::PARAM_INT, $type->toStatement($integer, $driver));
    }

    /**
     * Tests decimal from database are converted correctly to PHP
     */
    public function testDecimalToPHP(): void
    {
        $type = TypeFactory::build('decimal');
        $driver = $this->createStub(Driver::class);

        $this->assertSame('3.14159', $type->toPHP('3.14159', $driver));
        $this->assertSame('3.14159', $type->toPHP(3.141_59, $driver));
        $this->assertSame('3', $type->toPHP(3, $driver));
    }

    /**
     * Tests integers from PHP are converted correctly to statement value
     */
    public function testDecimalToStatement(): void
    {
        $type = TypeFactory::build('decimal');
        $string = '12.55';
        $driver = $this->createStub(Driver::class);
        $this->assertSame(PDO::PARAM_STR, $type->toStatement($string, $driver));
    }

    /**
     * Test setting instances into the factory/registry.
     */
    public function testSet(): void
    {
        $instance = $this->createStub(TypeInterface::class);
        TypeFactory::set('random', $instance);
        $this->assertSame($instance, TypeFactory::build('random'));
    }

    public function testRequestResetterRestoresTypeSettings(): void
    {
        TypeFactory::setMap($this->originalMap);
        $datetime = TypeFactory::build('datetime');
        $this->assertInstanceOf(DateTimeType::class, $datetime);
        $reset = TypeFactory::requestResetter();

        $scoped = TypeFactory::build('datetime');
        $this->assertInstanceOf(DateTimeType::class, $scoped);
        $scoped->setUserTimezone('America/New_York');
        $timestamp = TypeFactory::build('timestamp');
        TypeFactory::set('json', new StringType('json'));
        TypeFactory::map('scoped', StringType::class);
        $reset();

        $this->assertSame($datetime, TypeFactory::build('datetime'));
        $this->assertEquals(new DateTimeType('datetime'), $datetime);
        $this->assertNotSame($timestamp, TypeFactory::build('timestamp'));
        $this->assertInstanceOf(JsonType::class, TypeFactory::build('json'));
        $this->assertNull(TypeFactory::getMapped('scoped'));
    }

    public function testRequestResetterKeepsTypesWithoutMapping(): void
    {
        $reset = TypeFactory::requestResetter();
        $name = EnumType::from(ArticleStatus::class);
        $type = TypeFactory::build($name);
        $reset();

        $this->assertSame($type, TypeFactory::build($name));
    }
}
