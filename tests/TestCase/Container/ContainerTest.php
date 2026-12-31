<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\Container;

use BadMethodCallException;
use Cake\Container\Argument\Literal\CallableArgument;
use Cake\Container\Argument\Literal\ObjectArgument;
use Cake\Container\Container;
use Cake\Container\ContainerAwareTrait;
use Cake\Container\Definition\Definition;
use Cake\Container\Definition\DefinitionInterface;
use Cake\Container\Exception\ContainerException;
use Cake\Container\Exception\NotFoundException;
use Cake\Container\ReflectionContainer;
use Cake\Container\ResetInterface;
use Cake\Container\ServiceProvider\AbstractServiceProvider;
use Cake\Test\TestCase\Container\Asset\Bar;
use Cake\Test\TestCase\Container\Asset\BarInterface;
use Cake\Test\TestCase\Container\Asset\Foo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

class ContainerTest extends TestCase
{
    public function testResetDelegatesAfterFailure(): void
    {
        $outer = new Container();
        $first = new Container();
        $second = new Container();
        $first->addShared('failure', new class implements ResetInterface {
            public function reset(): void
            {
                throw new BadMethodCallException('reset');
            }
        });
        $first->get('failure');
        $second->addScoped('local', Foo::class);
        $outer->delegate($first)->delegate($second);
        $old = $outer->get('local');
        try {
            $outer->resetScope();
            $this->fail('Expected reset failure');
        } catch (BadMethodCallException $exception) {
            $this->assertSame('reset', $exception->getMessage());
        }
        $this->assertNotSame($old, $outer->get('local'));
    }

    public function testResetReleasesInstancesResolvedByLaterDelegate(): void
    {
        $outer = new Container();
        $first = new Container();
        $second = new Container();
        $first->addScoped('local', Foo::class);
        $service = new class ($outer) implements ResetInterface {
            public array $flushed = [];

            public function __construct(private Container $container)
            {
            }

            public function reset(): void
            {
                $this->flushed[] = [$this->container->get('local'), $this->container->get(Bar::class)];
            }
        };
        $second->addShared('logger', $service);
        // The same instance can be registered in several containers.
        $outer->addShared('logger', $service);
        $outer->disableAutoWiring()->delegate($first)->delegate($second);
        $outer->get('logger');
        $second->get('logger');
        $local = $outer->get('local');
        $auto = $outer->get(Bar::class);

        $outer->resetScope();
        $this->assertSame([[$local, $auto]], $service->flushed);
        $this->assertNotSame($local, $outer->get('local'));
        $this->assertNotSame($auto, $outer->get(Bar::class));
    }

    public function testResetSupportsCyclicDelegates(): void
    {
        $first = new Container();
        $second = new Container();
        $first->disableAutoWiring()->delegate($second);
        $second->disableAutoWiring()->delegate($first);
        $second->addScoped('local', Foo::class);
        $local = $first->get('local');
        $first->resetScope();
        $this->assertNotSame($local, $first->get('local'));
    }

    public function testResetCallsOverriddenDelegateMethod(): void
    {
        $outer = new Container();
        $delegate = new class extends Container {
            public int $calls = 0;

            public function resetScope(): void
            {
                $this->calls++;
                parent::resetScope();
            }
        };
        $outer->delegate($delegate);
        $outer->resetScope();
        $this->assertSame(1, $delegate->calls);
    }

    public function testResetHiddenScopedDefinition(): void
    {
        $container = new Container();
        $container->addScoped('local', Foo::class);
        $old = $container->get('local');
        $restore = $container->preserveDefinitions('local');
        $container->add('local', Bar::class);
        $container->resetScope();
        $restore();
        $this->assertNotSame($old, $container->get('local'));
    }

    public function testRejectUnsupportedScopedDefinition(): void
    {
        $container = new Container();
        $this->expectException(ContainerException::class);
        $container->addScoped('invalid', $this->createStub(DefinitionInterface::class));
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
    public function testScopedDefinitionRejectsInstances(mixed $concrete): void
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

    public function testScopedFactories(): void
    {
        $container = new Container();
        $container->addScoped('closure', static fn(): stdClass => new stdClass());
        $container->addScoped('invokable', new class {
            public function __invoke(): stdClass
            {
                return new stdClass();
            }
        });
        foreach (['closure', 'invokable'] as $id) {
            $first = $container->get($id);
            $this->assertSame($first, $container->get($id));
            $container->resetScope();
            $this->assertNotSame($first, $container->get($id));
        }
    }

    public function testRestoreTemporaryDefinitions(): void
    {
        $container = new Container();
        $original = $container->addShared('existing', Foo::class);
        $restore = $container->preserveDefinitions('existing', 'temporary');
        $container->add('existing', Bar::class);
        $container->add('temporary', Foo::class);
        $container->add('other', Bar::class);
        $restore();

        $this->assertSame($original, $container->extend('existing'));
        $this->assertFalse($container->hasDefinition('temporary'));
        $this->assertTrue($container->hasDefinition('other'));
    }

    public function testScopedDefinition(): void
    {
        $container = new Container();
        $definition = new Definition('local', Foo::class);
        $container->addScoped('local', $definition);
        $first = $container->get('local');
        $this->assertInstanceOf(Foo::class, $first);
        $this->assertSame($first, $container->get('local'));
        $container->resetScope();
        $this->assertNotSame($first, $container->get('local'));
    }

    public function testResetIncludesLateServicesAndContinuesAfterFailure(): void
    {
        $container = new Container();
        $late = new class implements ResetInterface {
            public int $calls = 0;

            public function reset(): void
            {
                $this->calls++;
            }
        };
        $container->addShared('late', $late);
        $container->addShared('first', new class ($container) implements ResetInterface {
            public function __construct(private Container $container)
            {
            }

            public function reset(): void
            {
                $this->container->get('late');
                throw new BadMethodCallException('first');
            }
        });
        $second = clone $late;
        $container->addShared('second', $second);
        $container->get('first');
        $container->get('second');
        try {
            $container->resetScope();
            $this->fail('Expected reset failure');
        } catch (BadMethodCallException $exception) {
            $this->assertSame('first', $exception->getMessage());
        }
        $this->assertSame(1, $second->calls);
        $this->assertSame(1, $late->calls);
    }

    public function testResetCanFlushCurrentScope(): void
    {
        $container = new Container();
        $container->addScoped('buffer', Foo::class);
        $service = new class ($container) implements ResetInterface {
            public array $flushed = [];

            public function __construct(private Container $container)
            {
            }

            public function reset(): void
            {
                $this->flushed = [$this->container->get('buffer'), $this->container->get(Bar::class)];
            }
        };
        $container->addShared('logger', $service);
        $container->get('logger');
        $buffer = $container->get('buffer');
        $auto = $container->get(Bar::class);
        $container->resetScope();

        $this->assertSame([$buffer, $auto], $service->flushed);
        $this->assertNotSame($buffer, $container->get('buffer'));
        $this->assertNotSame($auto, $container->get(Bar::class));
    }

    public function testResetScope(): void
    {
        $container = new Container();
        $container->addScoped('local', Foo::class)->addTag('group');
        $container->addShared('shared', Bar::class);
        $local = $container->get('local');
        $shared = $container->get('shared');
        $auto = $container->get(Foo::class);
        $this->assertSame([$local], $container->get('group'));
        $this->assertSame($auto, $container->get(Foo::class));

        $container->resetScope();
        $this->assertNotSame($local, $container->get('local'));
        $this->assertNotSame($auto, $container->get(Foo::class));
        $this->assertSame($shared, $container->get('shared'));
    }

    public function testResetOnlyResolvedSharedServicesOnce(): void
    {
        $container = new Container();
        $service = new class implements ResetInterface {
            public int $calls = 0;

            public function reset(): void
            {
                $this->calls++;
            }
        };
        $container->addShared('one', $service);
        $container->addShared('two', $service);
        $container->addShared('unused', static fn(): never => self::fail('Unexpected resolution'));
        $container->resetScope();
        $this->assertSame(0, $service->calls);
        $container->get('one');
        $container->get('two');
        $container->resetScope();
        $this->assertSame(1, $service->calls);
    }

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

        $restore = $container->preserveDefinitions(Foo::class);
        $foo = $container->get(Foo::class);
        $this->assertInstanceOf(Foo::class, $foo);
        $restore();
        $this->assertInstanceOf(Foo::class, $container->get(Foo::class));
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
}
