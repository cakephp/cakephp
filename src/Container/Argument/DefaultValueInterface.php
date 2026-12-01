<?php
declare(strict_types=1);

namespace Cake\Container\Argument;

interface DefaultValueInterface extends ArgumentInterface
{
    public function getDefaultValue(): mixed;
}
