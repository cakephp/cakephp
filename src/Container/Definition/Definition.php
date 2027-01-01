<?php
declare(strict_types=1);

namespace Cake\Container\Definition;

use Cake\Container\Argument\ArgumentInterface;
use Cake\Container\Argument\ArgumentResolverInterface;
use Cake\Container\Argument\ArgumentResolverTrait;
use Cake\Container\Argument\LiteralArgumentInterface;
use Cake\Container\ContainerAwareTrait;
use Cake\Container\Exception\ContainerException;
use Closure;
use ReflectionClass;

class Definition implements ArgumentResolverInterface, DefinitionInterface
{
    use ArgumentResolverTrait;
    use ContainerAwareTrait;

    protected string $alias;

    protected mixed $concrete;

    protected bool $shared = false;

    protected bool $scoped = false;

    protected array $tags = [];

    protected array $arguments = [];

    protected array $methods = [];

    protected mixed $resolved = null;

    protected array $recursiveCheck = [];

    public function __construct(string $id, mixed $concrete = null)
    {
        $id = static::normaliseAlias($id);

        $concrete ??= $id;
        $this->alias = $id;
        $this->concrete = $concrete;
    }

    /**
     * @inheritDoc
     */
    public function addTag(string $tag): DefinitionInterface
    {
        $this->tags[$tag] = true;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getTags(): array
    {
        return array_keys($this->tags);
    }

    /**
     * @inheritDoc
     */
    public function hasTag(string $tag): bool
    {
        return isset($this->tags[$tag]);
    }

    /**
     * @inheritDoc
     */
    public function setAlias(string $id): DefinitionInterface
    {
        $id = static::normaliseAlias($id);

        $this->alias = $id;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getAlias(): string
    {
        return $this->alias;
    }

    /**
     * @inheritDoc
     */
    public function setShared(bool $shared = true): DefinitionInterface
    {
        $this->shared = $shared;

        return $this;
    }

    /**
     * Release the instance at the end of each request or job.
     *
     * @internal
     * @throws \Cake\Container\Exception\ContainerException When the definition holds an existing instance.
     */
    public function setScoped(): void
    {
        $this->assertRecreatable($this->concrete);
        $this->scoped = true;
        $this->resolved = null;
    }

    /**
     * @internal
     */
    public function releaseScoped(): void
    {
        if ($this->scoped) {
            $this->resolved = null;
        }
    }

    /**
     * Capture the definition and return a callback that restores it.
     *
     * A shared instance created in the meantime is kept unless the definition was changed.
     *
     * @internal
     * @return \Closure(): void
     */
    public function requestResetter(): Closure
    {
        $original = clone $this;

        return function () use ($original): void {
            if (
                $this->concrete !== $original->concrete
                || $this->shared !== $original->shared
                || $this->arguments !== $original->arguments
                || $this->methods !== $original->methods
            ) {
                $this->resolved = $original->resolved;
            }
            $this->alias = $original->alias;
            $this->concrete = $original->concrete;
            $this->shared = $original->shared;
            $this->scoped = $original->scoped;
            $this->tags = $original->tags;
            $this->arguments = $original->arguments;
            $this->methods = $original->methods;
            $this->recursiveCheck = $original->recursiveCheck;
        };
    }

    /**
     * Reject instances because ending the scope could not replace them.
     */
    protected function assertRecreatable(mixed $concrete): void
    {
        $isFactory = !$concrete instanceof LiteralArgumentInterface && is_callable($concrete);
        if ($concrete instanceof ArgumentInterface) {
            $concrete = $concrete->getValue();
        }
        if (is_object($concrete) && !$isFactory) {
            throw new ContainerException(sprintf(
                'Scoped service `%s` cannot use an existing `%s` instance. Use a class name or factory instead.',
                $this->alias,
                get_debug_type($concrete),
            ));
        }
    }

    /**
     * @inheritDoc
     */
    public function isShared(): bool
    {
        return $this->shared;
    }

    /**
     * @inheritDoc
     */
    public function getConcrete(): mixed
    {
        return $this->concrete;
    }

    /**
     * @inheritDoc
     */
    public function setConcrete(mixed $concrete): DefinitionInterface
    {
        if ($this->scoped) {
            $this->assertRecreatable($concrete);
        }
        $this->concrete = $concrete;
        $this->resolved = null;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function addArgument(mixed $arg, ?string $name = null): DefinitionInterface
    {
        if ($name) {
            $this->arguments[$name] = $arg;
        } else {
            $this->arguments[] = $arg;
        }

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function addArguments(array $args): DefinitionInterface
    {
        foreach ($args as $argName => $arg) {
            if (is_string($argName)) {
                $this->addArgument($arg, $argName);
            } else {
                $this->addArgument($arg);
            }
        }

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function addMethodCall(string $method, array $args = []): DefinitionInterface
    {
        $this->methods[] = [
            'method' => $method,
            'arguments' => $args,
        ];

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function addMethodCalls(array $methods = []): DefinitionInterface
    {
        foreach ($methods as $method => $args) {
            $this->addMethodCall($method, $args);
        }

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function resolve(): mixed
    {
        if ($this->resolved !== null && $this->isShared()) {
            return $this->resolved;
        }

        return $this->resolveNew();
    }

    /**
     * @inheritDoc
     */
    public function resolveNew(): mixed
    {
        $concrete = $this->concrete;

        if (is_callable($concrete)) {
            $concrete = $this->resolveCallable($concrete);
        }

        if ($concrete instanceof LiteralArgumentInterface) {
            $this->resolved = $concrete->getValue();

            return $concrete->getValue();
        }

        if ($concrete instanceof ArgumentInterface) {
            $concrete = $concrete->getValue();
        }

        // Check if the container has a registered definition for this concrete class
        // before attempting to instantiate it directly. This ensures interface -> concrete
        // bindings respect existing definitions for the concrete class (fixes #275, #278).
        try {
            $container = $this->getContainer();
        } catch (ContainerException) {
            $container = null;
        }

        if (
            is_string($concrete)
            && $concrete !== $this->alias
            && $container !== null
            && $container->hasDefinition($concrete)
        ) {
            $this->recursiveCheck[] = $concrete;
            $concrete = $container->get($concrete);
            $this->resolved = $concrete;

            return $concrete;
        }

        if (is_string($concrete) && class_exists($concrete)) {
            $concrete = $this->resolveClass($concrete);
        }

        if (is_object($concrete)) {
            $concrete = $this->invokeMethods($concrete);
        }

        // stop recursive resolving
        if (is_string($concrete) && in_array($concrete, $this->recursiveCheck, true)) {
            $this->resolved = $concrete;

            return $concrete;
        }

        // if we still have a string, try to pull it from the container
        // this allows for `alias -> alias -> ... -> concrete
        if (is_string($concrete) && $container !== null && $container->has($concrete)) {
            $this->recursiveCheck[] = $concrete;
            $concrete = $container->get($concrete);
        }

        $this->resolved = $concrete;

        return $concrete;
    }

    protected function resolveCallable(callable $concrete): mixed
    {
        $resolved = $this->resolveArguments($this->arguments);

        return call_user_func_array($concrete, $resolved);
    }

    /**
     * @param class-string $concrete
     * @throws \ReflectionException
     */
    protected function resolveClass(string $concrete): object
    {
        $resolved = $this->resolveArguments($this->arguments);
        $reflection = new ReflectionClass($concrete);
        $instance = $reflection->newInstanceArgs($resolved);
        assert($instance !== null);

        return $instance;
    }

    protected function invokeMethods(object $instance): object
    {
        foreach ($this->methods as $method) {
            $args = $this->resolveArguments($method['arguments']);
            /** @var callable $callable */
            $callable = [$instance, $method['method']];
            call_user_func_array($callable, $args);
        }

        return $instance;
    }

    public static function normaliseAlias(string $alias): string
    {
        if (str_starts_with($alias, '\\')) {
            return substr($alias, 1);
        }

        return $alias;
    }
}
