<?php
declare(strict_types=1);

namespace Cake\Container\Definition;

use Cake\Container\ContainerAwareInterface;
use IteratorAggregate;

/**
 * @template-extends \IteratorAggregate<string, \Cake\Container\Definition\DefinitionInterface>
 */
interface DefinitionAggregateInterface extends ContainerAwareInterface, IteratorAggregate
{
    public function add(string $id, mixed $definition): DefinitionInterface;

    public function addShared(string $id, mixed $definition): DefinitionInterface;

    public function getDefinition(string $id): DefinitionInterface;

    public function has(string $id): bool;

    public function hasTag(string $tag): bool;

    public function resolve(string $id): mixed;

    public function resolveNew(string $id): mixed;

    public function resolveTagged(string $tag): array;

    public function resolveTaggedNew(string $tag): array;
}
