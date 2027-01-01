<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\AttributeResolver\ValueObject;

use Attribute;

#[Attribute]
class TestAttribute
{
    public function __construct(
        public string $value = 'test',
        public int $number = 42,
    ) {
    }
}
