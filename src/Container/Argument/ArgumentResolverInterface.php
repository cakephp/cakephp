<?php
declare(strict_types=1);

namespace Cake\Container\Argument;

use Cake\Container\ContainerAwareInterface;
use ReflectionFunctionAbstract;

interface ArgumentResolverInterface extends ContainerAwareInterface
{
    /**
     * @param array<\Cake\Container\Argument\ArgumentInterface|string> $arguments
     */
    public function resolveArguments(array $arguments): array;

    /**
     * @param \ReflectionFunctionAbstract $method
     * @param array $args
     */
    public function reflectArguments(ReflectionFunctionAbstract $method, array $args = []): array;
}
