<?php
declare(strict_types=1);

namespace Cake\Container\Argument;

interface ArgumentInterface
{
    public function getValue(): mixed;
}
