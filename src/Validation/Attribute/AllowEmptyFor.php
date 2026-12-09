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
 * Configure the {@see Validator::allowEmptyFor()} setting on an annotated property.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class AllowEmptyFor implements ValidationAttributeInterface
{
    /**
     * Set the options for this setting.
     *
     * @param int|null $flags A bitmask of EMPTY_* flags which specify what is empty.
     * @param \Cake\Validation\Enum\When|\Closure(array<string, mixed>): bool|bool $when Indicates when the field is allowed to be empty
     * @param string|null $message The message to show if the field is not
     */
    public function __construct(
        private ?int $flags = null,
        private When|Closure|bool $when = true,
        private ?string $message = null,
    ) {
    }

    /**
     * Configure the {@see Validator::allowEmptyFor()} setting on the selected field.
     */
    public function apply(Validator $validator, string $field): void
    {
        $validator->allowEmptyFor($field, $this->flags, $this->when, $this->message);
    }
}
