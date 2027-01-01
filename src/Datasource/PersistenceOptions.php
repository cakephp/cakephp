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
namespace Cake\Datasource;

/**
 * Options shared by persistence and application rule callbacks.
 */
abstract class PersistenceOptions
{
    protected const array DEFAULTS = [
        'atomic' => true,
        'checkRules' => true,
        '_primary' => true,
    ];

    /**
     * @param array<string, mixed> $extra Additional options for behaviors and event listeners.
     */
    public function __construct(
        public bool $atomic = true,
        public bool $checkRules = true,
        public bool $primary = true,
        public array $extra = [],
    ) {
    }

    /**
     * Export options for rules and associations that accept arrays.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'atomic' => $this->atomic,
            'checkRules' => $this->checkRules,
            '_primary' => $this->primary,
        ] + $this->extra;
    }
}
