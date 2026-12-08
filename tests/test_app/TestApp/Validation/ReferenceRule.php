<?php
declare(strict_types=1);

namespace TestApp\Validation;

use Attribute;
use Cake\Validation\Attribute\ValidationAttributeInterface;
use Cake\Validation\Validator;

/**
 * An application-defined attribute that adds rules through the public validator API.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class ReferenceRule implements ValidationAttributeInterface
{
    /**
     * Configure a custom rule for an application reference.
     */
    public function apply(Validator $validator, string $field): void
    {
        $validator->regex($field, '/^ref-/', 'Enter a reference with a ref- prefix');
    }
}
