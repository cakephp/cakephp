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
 * Tracks changes, validation results and persistence state for one entity.
 *
 * @internal
 */
class EntityState
{
    /**
     * Original values of modified fields, including null.
     *
     * @var array<string, mixed>
     */
    public array $original = [];

    /**
     * Field names recorded at hydration or when marking the entity clean.
     *
     * @var array<string, string>
     */
    public array $originalFields = [];

    /**
     * Modified and newly added field names.
     *
     * @var array<string, bool>
     */
    public array $dirty = [];

    /**
     * Whether this entity has yet to be persisted.
     */
    public bool $new = true;

    /**
     * Validation errors grouped by field.
     *
     * @var array<string, mixed>
     */
    public array $errors = [];

    /**
     * Submitted values rejected during validation.
     *
     * @var array<string, mixed>
     */
    public array $invalid = [];

    /**
     * Attribute defaults overridden at runtime on this entity.
     *
     * @var array{patchableWildcard?: true, hidden?: true, virtual?: true}
     */
    public array $overriddenDefaults = [];

    /**
     * Alias of the source repository.
     */
    public string $registryAlias = '';

    /**
     * Recursion guard when traversing associations for errors.
     */
    public bool $hasBeenVisited = false;

    /**
     * Discard changes and validation results when accepting the current field values.
     */
    public function clean(): void
    {
        $this->dirty = [];
        $this->errors = [];
        $this->invalid = [];
        $this->original = [];
    }

    /**
     * Append string messages and preserve keys for nested validation errors.
     *
     * @param array $errors Additional validation errors indexed by field.
     */
    public function mergeErrors(array $errors): void
    {
        foreach ($errors as $field => $error) {
            if (is_string($error)) {
                $this->errors[$field][] = $error;
                continue;
            }

            $this->errors[$field] ??= [];
            foreach ($error as $key => $value) {
                $this->errors[$field][$key] = $value;
            }
        }
    }
}
