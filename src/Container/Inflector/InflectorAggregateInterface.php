<?php
declare(strict_types=1);

namespace Cake\Container\Inflector;

use Cake\Container\ContainerAwareInterface;
use IteratorAggregate;

/**
 * @template-extends \IteratorAggregate<\Cake\Container\Inflector\Inflector>
 */
interface InflectorAggregateInterface extends ContainerAwareInterface, IteratorAggregate
{
    public function add(string $type, ?callable $callback = null): Inflector;

    public function inflect(mixed $object): mixed;
}
