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
namespace Cake\ORM;

use Cake\Datasource\PersistenceOptions;

/**
 * Options shared by delete callbacks and behaviors.
 */
class DeleteOptions extends PersistenceOptions
{
    /**
     * @internal
     * @param array<string, mixed> $options Legacy options and custom behavior or event options.
     */
    public static function resolve(array $options, ?bool $atomic = null, ?bool $checkRules = null): self
    {
        // Preserve explicit nulls and coerce only flags historically checked by truthiness.
        $values = $options + self::DEFAULTS;

        return new self(
            atomic: $atomic ?? $values['atomic'],
            checkRules: $checkRules ?? (bool)$values['checkRules'],
            primary: $values['_primary'],
            extra: array_diff_key($options, self::DEFAULTS),
        );
    }
}
