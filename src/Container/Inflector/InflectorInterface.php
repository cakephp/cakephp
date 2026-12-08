<?php
declare(strict_types=1);

namespace Cake\Container\Inflector;

interface InflectorInterface
{
    public function getType(): string;

    public function inflect(object $object): void;

    /**
     * @return $this
     */
    public function invokeMethod(string $name, array $args): self;

    /**
     * @return $this
     */
    public function invokeMethods(array $methods): self;

    /**
     * @return $this
     */
    public function setProperties(array $properties): self;

    /**
     * @return $this
     */
    public function setProperty(string $property, mixed $value): self;
}
