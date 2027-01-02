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
 * @since         3.0.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\ORM;

use Cake\Datasource\EntityInterface;
use Cake\Datasource\EntityMetadata;
use Cake\Datasource\EntityTrait;
use Cake\Datasource\Enum\GuardMode;
use Cake\Datasource\InvalidPropertyInterface;

/**
 * An entity represents a single result row from a repository. It exposes the
 * methods for retrieving and storing properties associated in this row.
 */
class Entity implements EntityInterface, InvalidPropertyInterface
{
    use EntityTrait;

    /**
     * Initializes the internal properties of this entity out of the
     * keys in an array. The following list of options can be used:
     *
     * - useSetters: whether to use internal setters for properties or not
     * - markClean: whether to mark all properties as clean after setting them
     * - markNew: whether this instance has not yet been persisted
     * - guard: the `\Cake\Datasource\Enum\GuardMode` for assignment. Defaults to `GuardMode::Disabled`.
     * - source: A string representing the alias of the repository this entity came from
     *
     * ### Example:
     *
     * ```
     *  $entity = new Entity(['id' => 1, 'name' => 'Andrew'])
     * ```
     *
     * @param array<string, mixed> $properties hash of properties to set in this entity
     * @param array<string, mixed> $options list of options to use when creating this entity
     */
    public function __construct(array $properties = [], array $options = [])
    {
        if (isset($options['source'])) {
            $this->setSource($options['source']);
        }

        if (isset($options['markNew'])) {
            $this->setNew($options['markNew']);
        }

        $markClean = $options['markClean'] ?? false;
        if ($properties !== []) {
            $useSetters = array_key_exists('useSetters', $options) ? $options['useSetters'] : true;
            $guard = array_key_exists('guard', $options) ? $options['guard'] : GuardMode::Disabled;
            if ($markClean && !$useSetters && $guard === GuardMode::Disabled) {
                $this->setOriginalField(array_keys($properties));

                $fields = EntityMetadata::$hydrationProperties[static::class]
                    ?? EntityMetadata::indexHydrationProperties(static::class);
                if ($fields === []) {
                    // Copy by value to preserve existing fields and detach references in the input row.
                    foreach ($properties as $field => $value) {
                        $this->dynamicFields[$field] = $value;
                    }

                    return;
                }

                foreach ($properties as $field => $value) {
                    $rp = $fields[$field] ?? null;
                    if ($rp) {
                        $rp->setRawValue($this, $value);
                        $this->assignedProps[$field] = true;
                    } else {
                        $this->dynamicFields[$field] = $value;
                    }
                }

                return;
            }

            $this->patch($properties, [
                'asOriginal' => true,
                'setter' => $useSetters,
                'guard' => $guard,
            ]);
        }

        if ($markClean) {
            $this->clean();
        }
    }
}
