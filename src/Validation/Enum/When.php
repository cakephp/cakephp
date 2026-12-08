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
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakephp.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         6.0.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Validation\Enum;

/**
 * Selects the record lifecycle in which a validation attribute applies.
 */
enum When: string
{
    /**
     * Apply the attribute when validating a new record.
     */
    case Create = 'create';

    /**
     * Apply the attribute when validating an existing record.
     */
    case Update = 'update';
}
