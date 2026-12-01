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
    /**
     * @param string $id
     * @param mixed $definition
     */
    public function add(string $id, mixed $definition): DefinitionInterface;

    /**
     * @param string $id
     * @param mixed $definition
     */
    public function addShared(string $id, mixed $definition): DefinitionInterface;

    /**
     * @param string $id
     */
    public function getDefinition(string $id): DefinitionInterface;

    /**
     * @param string $id
     */
    public function has(string $id): bool;

    /**
     * @param string $tag
     */
    public function hasTag(string $tag): bool;

    /**
     * @param string $id
     */
    public function resolve(string $id): mixed;

    /**
     * @param string $id
     */
    public function resolveNew(string $id): mixed;

    /**
     * @param string $tag
     */
    public function resolveTagged(string $tag): array;

    /**
     * @param string $tag
     */
    public function resolveTaggedNew(string $tag): array;
}
