<?php
declare(strict_types=1);

namespace Cake\Container\Definition;

use Cake\Container\ContainerAwareInterface;

interface DefinitionInterface extends ContainerAwareInterface
{
    /**
     * @return $this
     */
    public function addArgument(mixed $arg, ?string $name = null): self;

    /**
     * @return $this
     */
    public function addArguments(array $args): self;

    /**
     * @return $this
     */
    public function addMethodCall(string $method, array $args = []): self;

    /**
     * @return $this
     */
    public function addMethodCalls(array $methods = []): self;

    /**
     * @return $this
     */
    public function addTag(string $tag): self;

    public function getAlias(): string;

    public function getConcrete(): mixed;

    /**
     * @return array<string>
     */
    public function getTags(): array;

    public function hasTag(string $tag): bool;

    public function isShared(): bool;

    public function resolve(): mixed;

    public function resolveNew(): mixed;

    /**
     * @return $this
     */
    public function setAlias(string $id): self;

    /**
     * @return $this
     */
    public function setConcrete(mixed $concrete): self;

    /**
     * @return $this
     */
    public function setShared(bool $shared): self;
}
