<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\Container\Argument;

use Cake\Container\Argument\ArgumentResolverInterface;
use Cake\Container\Argument\ArgumentResolverTrait;
use Cake\Container\Argument\Literal;
use Cake\Container\Container;
use Cake\Container\ContainerAwareTrait;
use Cake\Test\TestCase\Container\Asset\Baz;
use Mockery;
use PHPUnit\Framework\TestCase;
use Psr\Container\NotFoundExceptionInterface;
use ReflectionClass;
use ReflectionFunctionAbstract;
use ReflectionNamedType;
use ReflectionParameter;

class ArgumentResolverTest extends TestCase
{
    public function testResolverResolvesFromContainer(): void
    {
        $resolver = new class implements ArgumentResolverInterface {
            use ArgumentResolverTrait;
            use ContainerAwareTrait;
        };

        $container = Mockery::mock(Container::class);

        $container
            ->shouldReceive('has')
            ->with('alias1')
            ->andReturn(true);

        $container
            ->shouldReceive('get')
            ->with('alias1')
            ->andReturn($resolver);

        $container
            ->shouldReceive('has')
            ->with('alias2')
            ->andReturn(false);

        /** @var Container $container */
        $resolver->setContainer($container);

        $args = $resolver->resolveArguments(['alias1', 'alias2']);

        $this->assertSame($resolver, $args[0]);
        $this->assertSame('alias2', $args[1]);
    }

    public function testResolverResolvesLiteralArguments(): void
    {
        $resolver = new class implements ArgumentResolverInterface {
            use ArgumentResolverTrait;
            use ContainerAwareTrait;
        };

        $container = $this->createMock(Container::class);

        $container
            ->expects($this->once())
            ->method('has')
            ->with(self::equalTo('alias1'))
            ->willReturn(true);

        $container
            ->expects($this->once())
            ->method('get')
            ->with(self::equalTo('alias1'))
            ->willReturn(new Literal\StringArgument('value1'));

        /** @var Container $container */
        $resolver->setContainer($container);

        $args = $resolver->resolveArguments(['alias1', new Literal\StringArgument('value2')]);

        self::assertSame('value1', $args[0]);
        self::assertSame('value2', $args[1]);
    }

    public function testResolverResolvesArgumentsViaReflection(): void
    {
        $method = $this->createMock(ReflectionFunctionAbstract::class);
        $param1 = $this->createMock(ReflectionParameter::class);
        $param2 = $this->createMock(ReflectionParameter::class);
        $param3 = $this->createMock(ReflectionParameter::class);
        $class = $this->createMock(ReflectionNamedType::class);
        $container = $this->createMock(Container::class);

        $class->expects(self::once())->method('getName')->willReturn('Class');
        $param1->expects(self::once())->method('getName')->willReturn('param1');
        $param1->expects(self::once())->method('getType')->willReturn($class);

        $param2->expects(self::once())->method('getName')->willReturn('param2');
        $param2->expects(self::once())->method('getType')->willReturn(null);
        $param2->expects(self::once())->method('isDefaultValueAvailable')->willReturn(true);
        $param2->expects(self::once())->method('getDefaultValue')->willReturn('value2');

        $param3->expects(self::once())->method('getName')->willReturn('param3');

        $method->expects(self::once())->method('getParameters')->willReturn([$param1, $param2, $param3]);

        $container->expects(self::once())->method('has')->with($this->equalTo('Class'))->willReturn(true);
        $container->expects(self::once())->method('get')->with($this->equalTo('Class'))->willReturn('classObject');

        $resolver = new class implements ArgumentResolverInterface {
            use ArgumentResolverTrait;
            use ContainerAwareTrait;
        };

        /** @var Container $container */
        $resolver->setContainer($container);

        $args = $resolver->reflectArguments($method, ['param3' => 'value3']);

        self::assertSame('classObject', $args[0]);
        self::assertSame('value2', $args[1]);
        self::assertSame('value3', $args[2]);
    }

    public function testResolvesDefaultValueArgument(): void
    {
        $resolver = new class implements ArgumentResolverInterface {
            use ArgumentResolverTrait;
            use ContainerAwareTrait;
        };

        $result = $resolver->reflectArguments((new ReflectionClass(Baz::class))->getConstructor());
        self::assertSame([null], $result);
    }

    public function testResolverThrowsExceptionWhenReflectionDoesNotResolve(): void
    {
        $this->expectException(NotFoundExceptionInterface::class);

        $method = $this->createMock(ReflectionFunctionAbstract::class);
        $param = $this->createMock(ReflectionParameter::class);

        $param->expects(self::once())->method('getName')->willReturn('param1');
        $param->expects(self::once())->method('getType')->willReturn(null);
        $param->expects(self::once())->method('isDefaultValueAvailable')->willReturn(false);

        $method->expects(self::once())->method('getParameters')->willReturn([$param]);

        $resolver = new class implements ArgumentResolverInterface {
            use ArgumentResolverTrait;
            use ContainerAwareTrait;
        };

        /** @var ReflectionFunctionAbstract $method */
        $resolver->reflectArguments($method);
    }
}
