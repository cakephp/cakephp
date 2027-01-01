<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\Container;

use BadMethodCallException;
use Cake\Container\Argument\Literal\CallableArgument;
use Cake\Container\Argument\Literal\ObjectArgument;
use Cake\Container\Argument\LiteralArgument;
use Cake\Container\Container;
use Cake\Container\ContainerAwareTrait;
use Cake\Container\Definition\Definition;
use Cake\Container\Exception\ContainerException;
use Cake\Container\Exception\NotFoundException;
use Cake\Container\ReflectionContainer;
use Cake\Container\ServiceProvider\AbstractServiceProvider;
use Cake\Test\TestCase\Container\Asset\Bar;
use Cake\Test\TestCase\Container\Asset\BarInterface;
use Cake\Test\TestCase\Container\Asset\Foo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

class ContainerTest extends TestCase
{
    public function testContainerAddsAndGets(): void
    {
        $container = new Container();
        $container->add(Foo::class);
        $this->assertTrue($container->has(Foo::class));
        $foo = $container->get(Foo::class);
        $this->assertInstanceOf(Foo::class, $foo);
    }

    public function testContainerAddsAndGetsRecursively(): void
    {
        $container = new Container();
        $container->add(Bar::class, Foo::class);
        $container->add(Foo::class);
        $this->assertTrue($container->has(Foo::class));
        $foo = $container->get(Bar::class);
        $this->assertInstanceOf(Foo::class, $foo);
    }

    public function testContainerAddsMultipleAndGets(): void
    {
        $container = new Container();
        $container->addDefinitions([
            Foo::class,
            Bar::class,
        ]);
        $this->assertTrue($container->has(Foo::class));
        $this->assertTrue($container->has(Bar::class));
        $foo = $container->get(Foo::class);
        $bar = $container->get(Bar::class);
        $this->assertInstanceOf(Foo::class, $foo);
        $this->assertInstanceOf(Bar::class, $bar);
    }

    public function testContainerAddsMultipleWithArgsAndGets(): void
    {
        $container = new Container();
        $container->addDefinitions([
            Foo::class => [Bar::class],
            Bar::class,
        ]);
        $this->assertTrue($container->has(Foo::class));
        $this->assertTrue($container->has(Bar::class));
        $foo = $container->get(Foo::class);
        $bar = $container->get(Bar::class);
        $this->assertInstanceOf(Foo::class, $foo);
        $this->assertInstanceOf(Bar::class, $bar);
        $this->assertInstanceOf(Bar::class, $foo->bar);
    }

    public function testContainerAddsMultipleWithCustomNamesAndGets(): void
    {
        $container = new Container();
        $container->addDefinitions([
            'foo' => Foo::class,
            'bar' => Bar::class,
        ]);
        $this->assertTrue($container->has('foo'));
        $this->assertTrue($container->has('bar'));
        $foo = $container->get('foo');
        $bar = $container->get('bar');
        $this->assertInstanceOf(Foo::class, $foo);
        $this->assertInstanceOf(Bar::class, $bar);
    }

    public function testContainerAddsAndGetsShared(): void
    {
        $container = new Container();
        $container->addShared(Foo::class);
        $this->assertTrue($container->has(Foo::class));

        $fooOne = $container->get(Foo::class);
        $fooTwo = $container->get(Foo::class);

        $this->assertInstanceOf(Foo::class, $fooOne);
        $this->assertInstanceOf(Foo::class, $fooTwo);
        $this->assertSame($fooOne, $fooTwo);
    }

    public function testContainerAddsAndGetsSharedByDefault(): void
    {
        $container = new Container()->defaultToShared();
        $container->add(Foo::class);
        $this->assertTrue($container->has(Foo::class));

        $fooOne = $container->get(Foo::class);
        $fooTwo = $container->get(Foo::class);

        $this->assertInstanceOf(Foo::class, $fooOne);
        $this->assertInstanceOf(Foo::class, $fooTwo);
        $this->assertSame($fooOne, $fooTwo);
    }

    public function testContainerConfigurationIsFluent(): void
    {
        $container = new Container();

        $this->assertSame($container, $container->defaultToShared()->disableAutoWiring());
        $this->assertFalse($container->has(Foo::class));

        $container->add(Foo::class);
        $this->assertSame($container->get(Foo::class), $container->get(Foo::class));

        $container->defaultToShared(false)->add(Bar::class);
        $this->assertNotSame($container->get(Bar::class), $container->get(Bar::class));
    }

    public function testContainerCanEnableAutoWiringFluently(): void
    {
        $container = new Container();

        $this->assertSame($container, $container->disableAutoWiring()->enableAutoWiring());
        $foo = $container->get(Foo::class);
        $this->assertInstanceOf(Foo::class, $foo);
        $this->assertSame($foo, $container->get(Foo::class));

        $container->disableAutoWiring()->enableAutoWiring(false);
        $foo = $container->get(Foo::class);
        $this->assertInstanceOf(Foo::class, $foo);
        $this->assertNotSame($foo, $container->get(Foo::class));
    }

    public function testContainerAddsAndGetsFromTag(): void
    {
        $container = new Container();
        $container->add(Foo::class)->addTag('foobar');
        $container->add(Bar::class)->addTag('foobar');
        $this->assertTrue($container->has(Foo::class));

        $arrayOf = $container->get('foobar');

        $this->assertTrue($container->has('foobar'));
        $this->assertIsArray($arrayOf);
        $this->assertCount(2, $arrayOf);
        $this->assertInstanceOf(Foo::class, $arrayOf[0]);
        $this->assertInstanceOf(Bar::class, $arrayOf[1]);
    }

    public function testContainerAddsAndGetsNewFromTag(): void
    {
        $container = new Container();
        $container->add(Foo::class)->addTag('foobar');
        $container->add(Bar::class)->addTag('foobar');
        $this->assertTrue($container->has(Foo::class));

        $arrayOf = $container->get('foobar');

        $this->assertTrue($container->has('foobar'));
        $this->assertIsArray($arrayOf);
        $this->assertCount(2, $arrayOf);
        $this->assertInstanceOf(Foo::class, $arrayOf[0]);
        $this->assertInstanceOf(Bar::class, $arrayOf[1]);

        $arrayOfTwo = $container->getNew('foobar');
        $this->assertNotSame($arrayOfTwo, $arrayOf);
    }

    public function testContainerAddsAndGetsWithServiceProvider(): void
    {
        $provider = new class extends AbstractServiceProvider
        {
            public function provides(string $id): bool
            {
                return $id === Foo::class;
            }

            public function register(): void
            {
                $this->getContainer()->add(Foo::class);
            }
        };

        $container = new Container();

        $container->addServiceProvider($provider);
        $this->assertTrue($container->has(Foo::class));

        $foo = $container->get(Foo::class);
        $this->assertInstanceOf(Foo::class, $foo);
    }

    public function testThrowsWhenServiceProviderLies(): void
    {
        $liar = new class extends AbstractServiceProvider
        {
            public function provides(string $id): bool
            {
                return true;
            }

            public function register(): void
            {
            }
        };

        $container = new Container();

        $container->addServiceProvider($liar);
        $this->assertTrue($container->has('lie'));

        $this->expectException(ContainerException::class);
        $container->get('lie');
    }

    public function testContainerAddsAndGetsFromDelegate(): void
    {
        $delegate = new ReflectionContainer();
        $container = new Container();
        $container->delegate($delegate);
        $foo = $container->get(Foo::class);
        $this->assertInstanceOf(Foo::class, $foo);
    }

    public function testContainerThrowsWhenCannotGetService(): void
    {
        $this->expectException(NotFoundException::class);
        $container = new Container();
        $container->disableAutoWiring();
        $this->assertFalse($container->has(Foo::class));
        $container->get(Foo::class);
    }

    public function testContainerCanExtendDefinition(): void
    {
        $container = new Container();
        $container->add(Foo::class);
        $definition = $container->extend(Foo::class);
        $this->assertSame(Foo::class, $definition->getAlias());
        $this->assertSame(Foo::class, $definition->getConcrete());
    }

    public function testContainerCanExtendDefinitionFromServiceProvider(): void
    {
        $provider = new class extends AbstractServiceProvider
        {
            public function provides(string $id): bool
            {
                return $id === Foo::class;
            }

            public function register(): void
            {
                $this->getContainer()->add(Foo::class);
            }
        };

        $container = new Container();
        $container->addServiceProvider($provider);
        $definition = $container->extend(Foo::class);
        $this->assertSame(Foo::class, $definition->getAlias());
        $this->assertSame(Foo::class, $definition->getConcrete());
    }

    public function testContainerThrowsWhenCannotGetDefinitionToExtend(): void
    {
        $this->expectException(NotFoundException::class);
        $container = new Container();
        $container->disableAutoWiring();
        $this->assertFalse($container->has(Foo::class));
        $container->extend(Foo::class);
    }

    public function testContainerAddsAndInvokesInflector(): void
    {
        $container = new Container();
        $container->inflector(Foo::class)->setProperty('bar', Bar::class);
        $container->add(Foo::class);
        $container->add(Bar::class);
        $foo = $container->get(Foo::class);
        $this->assertInstanceOf(Foo::class, $foo);
        $this->assertInstanceOf(Bar::class, $foo->bar);
    }

    public function testContainerAwareCannotBeUsedWithoutImplementingInterface(): void
    {
        $this->expectException(BadMethodCallException::class);

        $class = new class {
            use ContainerAwareTrait;
        };

        $container = new Container();
        $class->setContainer($container);
    }

    public function testNonExistentClassCausesException(): void
    {
        $container = new Container();
        $nonExistent = 'Cake\Test\TestCase\Container\NonExistent';
        $container->add($nonExistent);

        $this->assertTrue($container->has($nonExistent));
        $this->assertSame($nonExistent, $container->get($nonExistent));
    }

    /**
     * Test that named arguments work when all required arguments are provided.
     *
     * Note: Partial autowiring (where some args are named and others are auto-wired)
     * is not yet supported in Definition. For that use case, use Container::make().
     */
    public function testContainerResolvesWithNamedArgument(): void
    {
        $container = new Container();
        $container->add(Foo::class)
            ->addArgument(Bar::class, 'bar')
            ->addArgument('something', 'myString');
        $this->assertTrue($container->has(Foo::class));
        $foo = $container->get(Foo::class);
        $this->assertInstanceOf(Foo::class, $foo);
        $this->assertInstanceOf(Bar::class, $foo->bar);
        $this->assertSame('something', $foo->myString);
    }

    public function testContainerMakeWithArgs(): void
    {
        $container = new Container();
        $foo = $container->make(Foo::class, ['myString' => 'hello world']);
        $this->assertInstanceOf(Foo::class, $foo);
        $this->assertInstanceOf(Bar::class, $foo->bar);
        $this->assertSame('hello world', $foo->myString);
    }

    public function testContainerMakeAlwaysReturnsNewInstance(): void
    {
        $container = new Container();
        $fooOne = $container->make(Foo::class);
        $fooTwo = $container->make(Foo::class);
        $this->assertNotSame($fooOne, $fooTwo);
    }

    public function testInterfaceToImplementationUsesExistingDefinition(): void
    {
        $container = new Container();
        // Register Bar with specific configuration
        $container->addShared(Bar::class);

        // Map interface to the concrete class
        $container->add(BarInterface::class, Bar::class);

        // Get via interface should use the existing Bar definition
        $barFromInterface = $container->get(BarInterface::class);
        $barDirect = $container->get(Bar::class);

        $this->assertInstanceOf(Bar::class, $barFromInterface);
        // Should be the same instance because Bar is shared
        $this->assertSame($barDirect, $barFromInterface);
    }

    public function testHasDefinitionOnlyChecksExplicitDefinitions(): void
    {
        $container = new Container();
        $container->add(Foo::class);

        // hasDefinition should return true for explicitly added definitions
        $this->assertTrue($container->hasDefinition(Foo::class));

        // hasDefinition should return false for autowirable classes not explicitly added
        $this->assertFalse($container->hasDefinition(Bar::class));

        // but has() should return true because autowiring can resolve it
        $this->assertTrue($container->has(Bar::class));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function scopedInstanceProvider(): array
    {
        return [
            'instance' => [new stdClass()],
            'definition' => [new Definition('context', new stdClass())],
            'argument' => [new ObjectArgument(new stdClass())],
            'literal callable' => [new CallableArgument(static fn(): stdClass => new stdClass())],
        ];
    }

    #[DataProvider('scopedInstanceProvider')]
    public function testAddScopedRejectsInstances(mixed $concrete): void
    {
        $container = new Container();
        try {
            $container->addScoped('context', $concrete);
            $this->fail('Expected scoped instance to be rejected');
        } catch (ContainerException $exception) {
            $this->assertStringContainsString('class name or factory', $exception->getMessage());
        }
        $this->assertFalse($container->hasDefinition('context'));
    }

    public function testScopedDefinitionRejectsReplacementInstance(): void
    {
        $container = new Container();
        $definition = $container->addScoped('context', stdClass::class);
        try {
            $definition->setConcrete(new stdClass());
            $this->fail('Expected scoped instance to be rejected');
        } catch (ContainerException) {
            $this->assertSame(stdClass::class, $definition->getConcrete());
        }
    }

    public function testRequestResetterReleasesScopedInstances(): void
    {
        $container = new Container();
        $container->addScoped('scoped', stdClass::class)->addTag('group');
        $container->addScoped('factory', static fn(): stdClass => new stdClass());
        $container->addShared('shared', stdClass::class);
        $resolve = fn(): array => [$container->get('scoped'), $container->get('factory'), $container->get(Bar::class)];

        $bootstrap = $resolve();
        $this->assertSame($bootstrap, $resolve());

        $reset = $container->requestResetter();
        $first = $resolve();
        $shared = $container->get('shared');
        $this->assertSame([$first[0]], $container->get('group'));
        $reset();

        $second = $resolve();
        foreach ($first as $i => $instance) {
            $this->assertNotSame($bootstrap[$i], $instance, 'The scope starts with fresh instances.');
            $this->assertNotSame($instance, $second[$i]);
        }
        $this->assertSame($shared, $container->get('shared'), 'Shared instances are kept.');
    }

    public function testRequestResetterRemovesRegistrations(): void
    {
        $container = new Container();
        $container->add('replaced', Foo::class);
        $reset = $container->requestResetter();

        $container->add('replaced', Bar::class);
        $container->addShared('added', Bar::class);
        $container->inflector(Foo::class, fn(): never => $this->fail('The inflector should be removed.'));
        $delegate = new Container();
        $delegate->add('delegated', Bar::class);
        $container->delegate($delegate);
        $this->assertTrue($container->has('delegated'));
        $reset();

        $this->assertInstanceOf(Foo::class, $container->get('replaced'));
        $this->assertFalse($container->has('added'));
        $this->assertFalse($container->has('delegated'));
    }

    public function testRequestResetterIncludesDelegates(): void
    {
        $container = new Container();
        $delegate = new Container();
        $delegate->addScoped('scoped', stdClass::class);
        $container->delegate($delegate);
        $reset = $container->requestResetter();

        $instance = $container->get('scoped');
        $this->assertSame($instance, $container->get('scoped'));
        $reset();

        $this->assertNotSame($instance, $container->get('scoped'));
    }

    public function testRequestResetterRestoresExtendedDefinitions(): void
    {
        $container = new Container();
        $container->addScoped('context', Foo::class);
        $container->addShared('shared', stdClass::class);
        $container->addShared('lazy', stdClass::class);
        $shared = $container->get('shared');
        $reset = $container->requestResetter();

        $container->extend('context')->setConcrete(Bar::class)->addTag('tenant')->setShared(false);
        $container->extend('shared')->setConcrete(Bar::class);
        $this->assertInstanceOf(Bar::class, $container->get('context'));
        $this->assertInstanceOf(Bar::class, $container->get('shared'));
        $lazy = $container->get('lazy');
        $reset();

        $context = $container->get('context');
        $this->assertInstanceOf(Foo::class, $context);
        $this->assertSame($context, $container->get('context'));
        $this->assertFalse($container->has('tenant'));
        $this->assertSame($shared, $container->get('shared'));
        $this->assertSame($lazy, $container->get('lazy'), 'Shared instances created by the request are kept.');
    }

    public function testRequestResetterReleasesInstancesOfChangedDefinitions(): void
    {
        $container = new Container();
        $container->addShared('service', fn(string $name = 'default'): stdClass => (object)['name' => $name]);
        $reset = $container->requestResetter();

        $container->extend('service')->addArgument(new LiteralArgument('tenant'));
        $this->assertSame('tenant', $container->get('service')->name);
        $reset();

        $this->assertSame('default', $container->get('service')->name);
    }

    public function testRequestResetterRestoresDefaultToShared(): void
    {
        $container = new Container();
        $reset = $container->requestResetter();
        $container->defaultToShared();
        $reset();

        $container->add('service', stdClass::class);
        $this->assertNotSame($container->get('service'), $container->get('service'));
    }
}
