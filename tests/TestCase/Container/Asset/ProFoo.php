<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\Container\Asset;

class ProFoo
{
    /**
     * @var \Cake\Test\TestCase\Container\Asset\ProBar|null
     */
    public $bar;

    public function __construct(?ProBar $bar = null)
    {
        $this->bar = $bar;
    }
}
