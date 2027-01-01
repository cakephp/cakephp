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
 * Options shared by save callbacks and behaviors.
 */
class SaveOptions extends PersistenceOptions
{
    protected const array DEFAULTS = parent::DEFAULTS + [
        'associated' => true,
        'checkExisting' => true,
        '_cleanOnSuccess' => true,
    ];

    /**
     * @param array|string|bool $associated Associations to save. Normalized before Model.beforeSave.
     * @param array<string, mixed> $extra Additional options for behaviors and event listeners.
     */
    public function __construct(
        bool $atomic = true,
        public array|string|bool $associated = true,
        bool $checkRules = true,
        public bool $checkExisting = true,
        bool $primary = true,
        public bool $cleanOnSuccess = true,
        array $extra = [],
    ) {
        parent::__construct($atomic, $checkRules, $primary, $extra);
    }

    /**
     * @internal
     * @param array<string, mixed> $options Legacy options and custom behavior or event options.
     */
    public static function resolve(
        array $options,
        ?bool $atomic = null,
        array|string|bool|null $associated = null,
        ?bool $checkRules = null,
        ?bool $checkExisting = null,
    ): self {
        // Preserve explicit nulls and coerce only flags historically checked by truthiness.
        $values = $options + self::DEFAULTS;

        return new self(
            atomic: $atomic ?? $values['atomic'],
            associated: $associated ?? $values['associated'],
            checkRules: $checkRules ?? (bool)$values['checkRules'],
            checkExisting: $checkExisting ?? (bool)$values['checkExisting'],
            primary: $values['_primary'],
            cleanOnSuccess: (bool)$values['_cleanOnSuccess'],
            extra: array_diff_key($options, self::DEFAULTS),
        );
    }

    /**
     * A beforeSave listener can replace the normalized association map with a flag or alias.
     *
     * @internal
     */
    public function associationsToSave(AssociationCollection $associations): array
    {
        if (!is_array($this->associated)) {
            $this->associated = $associations->normalizeKeys($this->associated);
        }

        return $this->associated;
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'associated' => $this->associated,
            'checkExisting' => $this->checkExisting,
            '_cleanOnSuccess' => $this->cleanOnSuccess,
        ] + parent::toArray();
    }
}
