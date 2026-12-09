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
 * Selects the record lifecycle in which a validation condition applies.
 */
enum When: string
{
    /**
     * Apply the condition when validating a new record.
     */
    case Create = 'create';

    /**
     * Apply the condition when validating an existing record.
     */
    case Update = 'update';

    /**
     * Check whether this condition applies to a new or existing record.
     */
    public function matches(bool $newRecord): bool
    {
        return match ($this) {
            self::Create => $newRecord,
            self::Update => !$newRecord,
        };
    }
}
