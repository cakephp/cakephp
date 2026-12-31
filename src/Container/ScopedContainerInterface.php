<?php
declare(strict_types=1);

namespace Cake\Container;

use Cake\Container\Definition\DefinitionInterface;
use Closure;

interface ScopedContainerInterface extends ContainerInterface
{
    /**
     * Share a service until the next reset. Use a class name or factory to create fresh instances.
     *
     * @throws \Cake\Container\Exception\ContainerException When given an existing instance.
     */
    public function addScoped(string $id, mixed $concrete = null): DefinitionInterface;

    /**
     * Capture registrations that will be replaced temporarily during a request.
     *
     * @return \Closure(): void
     */
    public function preserveDefinitions(string ...$ids): Closure;

    /**
     * Release scoped instances and reset instantiated shared services.
     */
    public function resetScope(): void;
}
