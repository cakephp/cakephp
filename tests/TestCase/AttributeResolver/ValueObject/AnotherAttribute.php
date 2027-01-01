<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\AttributeResolver\ValueObject;

use Attribute;

#[Attribute]
class AnotherAttribute
{
    public function __construct(public string $name)
    {
    }
}
