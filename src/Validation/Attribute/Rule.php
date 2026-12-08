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
use Cake\Validation\ValidationRule;
use Cake\Validation\Validator;

/**
 * Adds a named rule using the same options as {@see Validator::add()}.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Rule implements ValidationAttributeInterface
{
    /**
     * Set the name and configuration of the rule.
     *
     * @param string $name The name of the rule.
     * @param \Cake\Validation\ValidationRule|array<string, mixed> $rule The rule configuration.
     */
    public function __construct(private string $name, private array|ValidationRule $rule = [])
    {
    }

    /**
     * Add the configured rule to the selected field.
     */
    public function apply(Validator $validator, string $field): void
    {
        $validator->add($field, $this->name, $this->rule);
    }
}
