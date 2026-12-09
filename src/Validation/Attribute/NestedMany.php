<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         6.0.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Validation\Attribute;

use Attribute;
use Cake\Validation\Enum\When;
use Cake\Validation\NestedAttributeValidator;
use Cake\Validation\Validator;
use Closure;

/**
 * Validates each array in a collection using property attributes or a configured validator.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class NestedMany implements ValidationAttributeInterface
{
    /**
     * Select the validator for each array in the collection.
     *
     * @param \Cake\Validation\Validator|class-string $source The class with attributes or a configured validator.
     * @param string|null $message An additional error message when nested validation fails.
     * @param \Cake\Validation\Enum\When|\Closure(array<string, mixed>): bool|null $when When nested validation applies.
     */
    public function __construct(
        private string|Validator $source,
        private ?string $message = null,
        private When|Closure|null $when = null,
    ) {
    }

    /**
     * Add the collection validator to the selected field.
     */
    public function apply(Validator $validator, string $field): void
    {
        $nested = is_string($this->source) ? new NestedAttributeValidator($this->source, $validator) : $this->source;
        $validator->addNestedMany($field, $nested, $this->message, $this->when);
    }
}
