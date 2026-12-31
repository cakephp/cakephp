<?php
declare(strict_types=1);

namespace Cake\Container;

use Cake\Container\Definition\Definition;
use Cake\Container\Definition\DefinitionAggregate;
use Cake\Container\Definition\DefinitionAggregateInterface;
use Cake\Container\Definition\DefinitionInterface;
use Cake\Container\Exception\ContainerException;
use Cake\Container\Exception\NotFoundException;
use Cake\Container\Inflector\InflectorAggregate;
use Cake\Container\Inflector\InflectorAggregateInterface;
use Cake\Container\Inflector\InflectorInterface;
use Cake\Container\ServiceProvider\ServiceProviderAggregate;
use Cake\Container\ServiceProvider\ServiceProviderAggregateInterface;
use Cake\Container\ServiceProvider\ServiceProviderInterface;
use Closure;
use Psr\Container\ContainerInterface as PsrContainerInterface;
use Throwable;
use WeakMap;

class Container implements ScopedContainerInterface
{
    /**
     * Keep temporarily hidden definitions in scope until their restoration callback is released.
     *
     * @var \WeakMap<\Closure, list<\Cake\Container\Definition\DefinitionInterface>>
     */
    private WeakMap $preserved;

    private bool $resetting = false;

    /**
     * Services already reset by the current pass, shared with delegates so each one resets once.
     *
     * @var \WeakMap<\Cake\Container\ResetInterface, true>|null
     */
    private ?WeakMap $resetCompleted = null;

    protected bool $defaultToShared = false;

    /**
     * @var array<\Psr\Container\ContainerInterface>
     */
    protected array $delegates = [];

    public function __construct(
        protected DefinitionAggregateInterface $definitions = new DefinitionAggregate(),
        protected ServiceProviderAggregateInterface $providers = new ServiceProviderAggregate(),
        protected InflectorAggregateInterface $inflectors = new InflectorAggregate(),
    ) {
        $this->preserved = new WeakMap();
        $this->definitions->setContainer($this);
        $this->providers->setContainer($this);
        $this->inflectors->setContainer($this);

        $this->enableAutoWiring();
    }

    /**
     * @inheritDoc
     */
    public function add(string $id, mixed $concrete = null): DefinitionInterface
    {
        $concrete ??= $id;

        if ($this->defaultToShared) {
            return $this->addShared($id, $concrete);
        }

        return $this->definitions->add($id, $concrete);
    }

    /**
     * @inheritDoc
     */
    public function addShared(string $id, mixed $concrete = null): DefinitionInterface
    {
        $concrete ??= $id;

        return $this->definitions->addShared($id, $concrete);
    }

    /**
     * @inheritDoc
     */
    public function addScoped(string $id, mixed $concrete = null): DefinitionInterface
    {
        if ($concrete instanceof DefinitionInterface && !$concrete instanceof Definition) {
            throw new ContainerException('Scoped registrations require a CakePHP definition.');
        }
        $definition = $concrete instanceof Definition ? $concrete : new Definition($id, $concrete);
        $definition->setScoped();

        return $this->definitions->addShared($id, $definition);
    }

    /**
     * @inheritDoc
     */
    public function preserveDefinitions(string ...$ids): Closure
    {
        if (!$this->definitions instanceof DefinitionAggregate) {
            throw new ContainerException('Preserving registrations requires the default definition aggregate.');
        }

        $original = [];
        foreach ($ids as $id) {
            if (!$this->hasDefinition($id) && $this->providers->provides($id)) {
                $this->providers->register($id);
            }
            if ($this->hasDefinition($id)) {
                $original[] = $this->definitions->getDefinition($id);
            }
        }
        $restore = $this->definitions->preserveDefinitions(...$ids);
        $this->preserved[$restore] = $original;

        return $restore;
    }

    /**
     * @return iterable<\Cake\Container\Definition\DefinitionInterface>
     */
    private function scopeDefinitions(): iterable
    {
        yield from $this->definitions;
        foreach ($this->preserved as $definitions) {
            yield from $definitions;
        }
    }

    /**
     * Collect this container and its delegates, skipping cycles and resets already in progress.
     *
     * @param array<int, self> $containers
     * @return array<int, self>
     */
    private function scopeContainers(array $containers = []): array
    {
        $id = spl_object_id($this);
        if ($this->resetting || isset($containers[$id])) {
            return $containers;
        }
        $containers[$id] = $this;
        foreach ($this->delegates as $delegate) {
            if ($delegate instanceof self) {
                $containers = $delegate->scopeContainers($containers);
            }
        }

        return $containers;
    }

    /**
     * Reset shared services, including those first resolved by another container's callback.
     *
     * @param array<int, self> $containers
     * @param \WeakMap<\Cake\Container\ResetInterface, true> $reset Services that were already reset.
     */
    private function resetServices(array $containers, WeakMap $reset): ?Throwable
    {
        $failure = null;
        do {
            $changed = false;
            foreach ($containers as $container) {
                foreach ($container->scopeDefinitions() as $definition) {
                    if (!$definition instanceof Definition) {
                        continue;
                    }
                    $service = $definition->getResettableService();
                    if ($service === null || isset($reset[$service])) {
                        continue;
                    }
                    $changed = true;
                    $reset[$service] = true;
                    try {
                        $service->reset();
                    } catch (Throwable $exception) {
                        $failure ??= $exception;
                    }
                }
            }
        } while ($changed);

        return $failure;
    }

    /**
     * Discard scoped and autowired instances without running reset callbacks.
     */
    private function releaseScope(): void
    {
        foreach ($this->scopeDefinitions() as $definition) {
            if ($definition instanceof Definition) {
                $definition->resetScope();
            }
        }
        foreach ($this->delegates as $delegate) {
            if ($delegate instanceof ReflectionContainer) {
                $delegate->clear();
            }
        }
    }

    /**
     * @inheritDoc
     */
    public function resetScope(): void
    {
        if ($this->resetting) {
            return;
        }
        $containers = $this->scopeContainers();
        $isRoot = $this->resetCompleted === null;
        if ($isRoot) {
            $this->resetCompleted = new WeakMap();
        }
        $reset = $this->resetCompleted;
        foreach ($containers as $container) {
            $container->resetCompleted = $reset;
        }
        $this->resetting = true;
        try {
            $failure = $this->resetServices($containers, $reset);
            foreach ($this->delegates as $delegate) {
                if (!$delegate instanceof ScopedContainerInterface) {
                    continue;
                }
                try {
                    $delegate->resetScope();
                } catch (Throwable $exception) {
                    $failure ??= $exception;
                }
            }
            // Custom delegates can resolve more shared services while resetting.
            $lateFailure = $this->resetServices($containers, $reset);
            $failure ??= $lateFailure;
        } finally {
            $this->resetting = false;
            // Callbacks can resolve instances from any container, so release them all at the end.
            foreach ($containers as $container) {
                $container->releaseScope();
                if ($isRoot) {
                    $container->resetCompleted = null;
                }
            }
        }
        if ($failure !== null) {
            throw $failure;
        }
    }

    /**
     * Add multiple definitions at once.
     *
     * Examples:
     *
     * ```
     * $container->addDefinitions([
     *     Foo::class,
     *     Bar::class
     * ]);
     * ```
     *
     * ```
     * $container->addDefinitions([
     *     Foo::class => [Bar::class],
     *     Bar::class
     * ]);
     * ```
     *
     * ```
     * $container->addDefinitions([
     *    'foo' => Foo::class,
     *    'bar' => Bar::class
     * ]);
     * ```
     *
     * @param array<int|string, array<class-string>|class-string> $definitions
     */
    public function addDefinitions(array $definitions): ContainerInterface
    {
        foreach ($definitions as $id => $definition) {
            if (is_int($id) && is_string($definition)) {
                $this->add($definition);
            } elseif (is_string($id) && is_string($definition)) {
                $this->add($id, $definition);
            } elseif (is_string($id) && is_array($definition)) {
                $this->add($id)
                    ->addArguments($definition);
            }
        }

        return $this;
    }

    /**
     * @return $this
     */
    public function defaultToShared(bool $shared = true): static
    {
        $this->defaultToShared = $shared;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function extend(string $id): DefinitionInterface
    {
        if ($this->providers->provides($id)) {
            $this->providers->register($id);
        }

        if ($this->definitions->has($id)) {
            return $this->definitions->getDefinition($id);
        }

        throw new NotFoundException(sprintf(
            'Unable to extend alias (%s) as it is not being managed as a definition',
            $id,
        ));
    }

    /**
     * @inheritDoc
     */
    public function addServiceProvider(ServiceProviderInterface $provider): ContainerInterface
    {
        $this->providers->add($provider);

        return $this;
    }

    /**
     * @template RequestedType
     * @param class-string<RequestedType>|string $id
     * @return RequestedType|mixed
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \Psr\Container\NotFoundExceptionInterface
     */
    public function get(string $id): mixed
    {
        return $this->resolve($id);
    }

    /**
     * @template RequestedType
     * @param class-string<RequestedType>|string $id
     * @return RequestedType|mixed
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \Psr\Container\NotFoundExceptionInterface
     */
    public function getNew(mixed $id): mixed
    {
        return $this->resolve($id, true);
    }

    /**
     * Resolve an entry with specific constructor arguments.
     *
     * Unlike `get()`, this method allows passing specific constructor arguments
     * that will be used during autowiring. Arguments can be passed by name.
     *
     * Example:
     * ```
     * $container->make(MyService::class, ['configValue' => 'foo']);
     * ```
     *
     * @template RequestedType
     * @param class-string<RequestedType>|string $id
     * @param array<string, mixed> $args Named arguments to pass to the constructor
     * @return RequestedType|mixed
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \Psr\Container\NotFoundExceptionInterface
     */
    public function make(string $id, array $args = []): mixed
    {
        return $this->resolve($id, true, $args);
    }

    /**
     * @inheritDoc
     */
    public function has($id): bool
    {
        if ($this->definitions->has($id)) {
            return true;
        }

        if ($this->definitions->hasTag($id)) {
            return true;
        }

        if ($this->providers->provides($id)) {
            return true;
        }

        return array_any($this->delegates, fn(PsrContainerInterface $delegate): bool => $delegate->has($id));
    }

    /**
     * @inheritDoc
     */
    public function hasDefinition(string $id): bool
    {
        return $this->definitions->has($id);
    }

    /**
     * @inheritDoc
     */
    public function inflector(string $type, ?callable $callback = null): InflectorInterface
    {
        return $this->inflectors->add($type, $callback);
    }

    /**
     * @inheritDoc
     */
    public function delegate(PsrContainerInterface $container): ContainerInterface
    {
        $this->delegates[] = $container;

        if ($container instanceof ContainerAwareInterface) {
            $container->setContainer($this);
        }

        return $this;
    }

    /**
     * @return $this
     */
    public function enableAutoWiring(bool $cache = true): static
    {
        $this->delegate(new ReflectionContainer($cache));

        return $this;
    }

    /**
     * @return $this
     */
    public function disableAutoWiring(): static
    {
        $this->delegates = [];

        return $this;
    }

    /**
     * @param array<string, mixed> $args
     * @return mixed|object|array|null|void
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \Psr\Container\NotFoundExceptionInterface
     */
    protected function resolve(mixed $id, bool $new = false, array $args = []): mixed
    {
        if ($this->definitions->has($id)) {
            $resolved = $new ? $this->definitions->resolveNew($id) : $this->definitions->resolve($id);

            return $this->inflectors->inflect($resolved);
        }

        if ($this->definitions->hasTag($id)) {
            $arrayOf = $new
                ? $this->definitions->resolveTaggedNew($id)
                : $this->definitions->resolveTagged($id);

            array_walk($arrayOf, function (object &$resolved): void {
                $resolved = $this->inflectors->inflect($resolved);
            });

            return $arrayOf;
        }

        if ($this->providers->provides($id)) {
            $this->providers->register($id);

            if (!$this->definitions->has($id) && !$this->definitions->hasTag($id)) {
                throw new ContainerException(sprintf('Service provider lied about providing (%s) service', $id));
            }

            return $this->resolve($id, $new, $args);
        }

        foreach ($this->delegates as $delegate) {
            if ($delegate->has($id)) {
                // Use getNew() for ReflectionContainer when $new is true or args are provided
                if ($delegate instanceof ReflectionContainer) {
                    $resolved = $new || $args !== []
                        ? $delegate->getNew($id, $args)
                        : $delegate->get($id, $args);
                } else {
                    $resolved = $delegate->get($id);
                }

                return $this->inflectors->inflect($resolved);
            }
        }

        throw new NotFoundException(sprintf('Alias (%s) is not being managed by the container or delegates', $id));
    }
}
