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
use Cake\Validation\Validator;
use Closure;

/**
 * Add the {@see \Cake\Validation\Validation::multiple()} rule on an annotated property.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Multiple implements ValidationAttributeInterface
{
    /**
     * Set the options for this rule.
     *
     * @param array<string, mixed> $options Options for the check.
     * @param bool $caseInsensitive Set to true for case insensitive comparison.
     * @param string|null $message The error message when the rule fails.
     * @param \Cake\Validation\Enum\When|\Closure(array<string, mixed>): bool|null $when When the rule applies.
     */
    public function __construct(
        private array $options = [],
        private bool $caseInsensitive = false,
        private ?string $message = null,
        private When|Closure|null $when = null,
    ) {
    }

    /**
     * Add the {@see \Cake\Validation\Validation::multiple()} rule on the selected field.
     */
    public function apply(Validator $validator, string $field): void
    {
        $validator->add($field, 'multiple', [
            'rule' => ['multiple', $this->options, $this->caseInsensitive],
            'message' => $this->message,
            'on' => $this->when,
        ]);
    }
}
