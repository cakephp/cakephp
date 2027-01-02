<?php
declare(strict_types=1);

namespace Cake\Container;

use Cake\Container\Definition\DefinitionInterface;
use Cake\Container\Inflector\InflectorInterface;
use Cake\Container\ServiceProvider\ServiceProviderInterface;
use Closure;
use Psr\Container\ContainerInterface as PsrContainerInterface;

interface ContainerInterface extends PsrContainerInterface
{
    /**
     * Finds an entry of the container by its identifier and returns it.
     *
     * @template T of object
     * @param class-string<T>|string $id Identifier of the entry to look for.
     * @return ($id is class-string<T> ? T : mixed)
     * @throws \Psr\Container\NotFoundExceptionInterface No entry was found for **this** identifier.
     * @throws \Psr\Container\ContainerExceptionInterface Error while retrieving the entry.
     */
    public function get(string $id);

    public function add(string $id, mixed $concrete = null): DefinitionInterface;

    /**
     * Add multiple definitions at once.
     *
     * Supports multiple formats:
     * - `[Foo::class]` - class name as value, registers as itself
     * - `['alias' => Foo::class]` - alias as key, class as value
     * - `[Foo::class => [Bar::class]]` - class with constructor arguments
     *
     * @param array<int|string, array<class-string>|class-string> $definitions
     */
    public function addDefinitions(array $definitions): self;

    public function addServiceProvider(ServiceProviderInterface $provider): self;

    /**
     * Share one instance for the duration of a request or job. Use a class name or factory.
     *
     * @throws \Cake\Container\Exception\ContainerException When given an existing instance.
     */
    public function addScoped(string $id, mixed $concrete = null): DefinitionInterface;

    public function addShared(string $id, mixed $concrete = null): DefinitionInterface;

    /**
     * @param \Psr\Container\ContainerInterface $container The container instance to use as delegation
     */
    public function delegate(PsrContainerInterface $container): self;

    public function extend(string $id): DefinitionInterface;

    public function getNew(mixed $id): mixed;

    /**
     * Check if the container has a registered definition for the given id.
     *
     * Unlike `has()`, this only checks explicit definitions, not service providers
     * or delegate containers.
     */
    public function hasDefinition(string $id): bool;

    public function inflector(string $type, ?callable $callback = null): InflectorInterface;

    /**
     * Start with fresh scoped instances and return a callback that ends the scope.
     *
     * The callback releases scoped and autowired instances and removes registrations made in the
     * meantime. Shared instances are kept.
     *
     * @return \Closure(): void
     */
    public function requestResetter(): Closure;
}
