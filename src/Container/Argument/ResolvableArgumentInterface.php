<?php
declare(strict_types=1);

namespace Cake\Container\Argument;

interface ResolvableArgumentInterface extends ArgumentInterface
{
    public function getValue(): string;
}
