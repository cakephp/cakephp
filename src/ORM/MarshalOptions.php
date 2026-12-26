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

/**
 * Options shared by the marshaller, behaviors and event listeners for one record.
 *
 * Changes made in Model.beforeMarshal apply only to the current record.
 */
class MarshalOptions
{
    /**
     * @param list<string>|null $fields Fields to assign.
     * @param array<string, bool>|null $patchableFields Field patchability overrides.
     * @param bool|null $forceNew Leave null to respect nested association settings.
     * @param array<array-key, mixed> $extra Additional options for behaviors and event listeners.
     */
    public function __construct(
        public string|bool $validate = true,
        public array $associated = [],
        public ?array $fields = null,
        public ?array $patchableFields = null,
        public bool $strictFields = false,
        public ?bool $forceNew = null,
        public bool $onlyIds = false,
        public ?Association $association = null,
        public ?string $junctionProperty = null,
        public bool $isMerge = false,
        public array $extra = [],
    ) {
    }

    /**
     * Resolve named arguments before falling back to legacy options and table defaults.
     *
     * @internal
     * @param array<string, mixed> $options Legacy options and custom behavior or event options.
     * @param list<string>|null $fields Fields to assign.
     * @param array<string, bool>|null $patchableFields Field patchability overrides.
     * @param \Cake\ORM\AssociationCollection|null $associations Default associations for table calls only.
     */
    public static function resolve(
        array $options,
        string|bool|null $validate = null,
        ?array $associated = null,
        ?array $fields = null,
        ?array $patchableFields = null,
        ?bool $strictFields = null,
        ?bool $forceNew = null,
        ?AssociationCollection $associations = null,
    ): self {
        if ($fields === null && isset($options['fields'])) {
            $fields = array_values((array)$options['fields']);
        }

        $config = new self(
            validate: $validate ?? $options['validate'] ?? true,
            associated: $associated ?? (array)($options['associated'] ?? $associations?->keys()),
            fields: $fields,
            patchableFields: $patchableFields ?? $options['patchableFields'] ?? null,
            strictFields: $strictFields ?? $options['strictFields'] ?? false,
            forceNew: $forceNew ?? $options['forceNew'] ?? null,
            onlyIds: $options['onlyIds'] ?? false,
            association: $options['association'] ?? null,
            junctionProperty: $options['junctionProperty'] ?? null,
        );
        if ($options !== []) {
            // A legacy option named `extra` is itself a custom option.
            $known = (array)$config;
            unset($known['extra']);
            $config->extra = array_diff_key($options, $known);
        }

        return $config;
    }
}
