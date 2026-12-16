<?php
declare(strict_types=1);

namespace Cake\Container;

use Cake\Container\Definition\DefinitionInterface;
use Cake\Container\Inflector\InflectorInterface;
use Cake\Container\ServiceProvider\ServiceProviderInterface;
use Psr\Container\ContainerInterface;

interface DefinitionContainerInterface extends ContainerInterface
{
    /**
     * @param string $id
     * @param mixed $concrete
     */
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

    /**
     * @param \Cake\Container\ServiceProvider\ServiceProviderInterface $provider
     */
    public function addServiceProvider(ServiceProviderInterface $provider): self;

    /**
     * @param string $id
     * @param mixed $concrete
     */
    public function addShared(string $id, mixed $concrete = null): DefinitionInterface;

    /**
     * @param string $id
     */
    public function extend(string $id): DefinitionInterface;

    /**
     * @param mixed $id
     */
    public function getNew(mixed $id): mixed;

    /**
     * Check if the container has a registered definition for the given id.
     *
     * Unlike `has()`, this only checks explicit definitions, not service providers
     * or delegate containers.
     *
     * @param string $id
     */
    public function hasDefinition(string $id): bool;

    /**
     * @param string $type
     * @param callable|null $callback
     */
    public function inflector(string $type, ?callable $callback = null): InflectorInterface;
}
