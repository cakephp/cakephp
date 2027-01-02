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

use Cake\Validation\Validator;

/**
 * Configures a validator from an attribute declared on a property.
 */
interface ValidationAttributeInterface
{
    /**
     * Apply the attribute to the input field named by the property.
     *
     * @param \Cake\Validation\Validator $validator The validator receiving the rules.
     * @param string $field The property and input field name.
     */
    public function apply(Validator $validator, string $field): void;
}
