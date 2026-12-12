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
namespace Cake\Datasource;

use Cake\Collection\Collection;
use Cake\Core\Reflection\PropertyMetadataFactory;
use Cake\Datasource\Attribute\Guarded;
use Cake\Datasource\Attribute\Hidden;
use Cake\Datasource\Attribute\Patchable;
use Cake\Datasource\Exception\MissingPropertyException;
use Cake\Utility\Hash;
use Cake\Utility\Inflector;
use Error;
use InvalidArgumentException;
use ReflectionProperty;

/**
 * An entity represents a single result row from a repository. It exposes the
 * methods for retrieving and storing fields associated in this row.
 *
 * @require-implements \Cake\Datasource\EntityInterface
 */
trait EntityTrait
{
    /**
     * Hold values fields which do not have corresponding class properties.
     *
     * @var array<array-key, mixed>
     */
    protected array $dynamicFields = [];

    /**
     * Tracks field names that have been routed into declared class properties
     * through the entity API (set()/patch()/hydration).
     *
     * Fields stored in $dynamicFields are tracked by that array's keys, this
     * map only covers values living inside declared properties.
     *
     * @var array<string, true>
     */
    protected array $assignedProps = [];

    /**
     * Holds all fields that have been changed and their original values for this entity.
     *
     * @var array<string, mixed>
     */
    protected array $original = [];

    /**
     * Holds all fields that have been initially set on instantiation, or after marking as clean
     *
     * @var array<string, string>
     */
    protected array $originalFields = [];

    /**
     * List of field names that should **not** be included in JSON or Array
     * representations of this Entity.
     *
     * @var array<string>
     */
    protected array $hidden = [];

    /**
     * Whether the instance's hidden list already represents its effective configuration.
     */
    protected bool $hiddenFieldsOverridden = false;

    /**
     * List of computed or virtual fields that **should** be included in JSON or array
     * representations of this Entity. If a field is present in both _hidden and _virtual
     * the field will **not** be in the array/JSON versions of the entity.
     *
     * @var array<string>
     */
    protected array $virtual = [];

    /**
     * Holds a list of the fields that were modified or added after this object
     * was originally created.
     *
     * @var array<string, bool>
     */
    protected array $dirty = [];

    /**
     * Holds a cached list of getters/setters per class
     *
     * @var array<string, array<string, array<string, string>>>
     */
    protected static array $accessors = [];

    /**
     * Per-class cache of ReflectionProperty instances for concrete field properties.
     *
     * @var array<class-string, array<string, \ReflectionProperty|false>>
     */
    protected static array $reflectionCache = [];

    /**
     * Indicates whether this entity is yet to be persisted.
     * Entities default to assuming they are new. You can use Table::persisted()
     * to set the new flag on an entity based on records in the database.
     */
    protected bool $new = true;

    /**
     * List of errors per field as stored in this object.
     *
     * @var array<string, mixed>
     */
    protected array $errors = [];

    /**
     * List of invalid fields and their data for errors upon validation/patching.
     *
     * @var array<string, mixed>
     */
    protected array $invalid = [];

    /**
     * Map of fields in this entity that can be safely mass assigned.
     * Each field name points to a boolean indicating its status.
     * An empty array leaves the patchable defaults to attribute declarations.
     *
     * The special field '\*' can also be mapped, meaning that any other field
     * not defined in the map will take its value. For example, `'*' => true`
     * means that any field not defined in the map will be patchable for mass
     * assignment by default.
     *
     * @var array<string, bool>
     */
    protected array $patchable = ['*' => true];

    /**
     * Field defaults derived from attributes, indexed by concrete entity class.
     *
     * @var array<class-string, array{patchable: array<string, bool>, suppressDefaultWildcard: bool, hidden: list<string>}>
     */
    protected static array $entityFieldMetadata = [];

    /**
     * Whether guarded writes use a wildcard explicitly set on this instance.
     */
    protected bool $patchableWildcardOverridden = false;

    /**
     * The alias of the repository this entity came from
     */
    protected string $registryAlias = '';

    /**
     * Storing the current visitation status while recursing through entities getting errors.
     */
    protected bool $hasBeenVisited = false;

    /**
     * Whether the presence of a field is checked when accessing a property.
     *
     * If enabled an exception will be thrown when trying to access a non-existent property.
     */
    protected bool $requireFieldPresence = false;

    /**
     * Map of properties that are not treated as fields.
     *
     * @var array<string, true>
     */
    protected static array $restrictedProperties = [
        'dynamicFields' => true,
        'reflectionCache' => true,
        'assignedProps' => true,
        'original' => true,
        'originalFields' => true,
        'hidden' => true,
        'hiddenFieldsOverridden' => true,
        'virtual' => true,
        'dirty' => true,
        'accessors' => true,
        'new' => true,
        'errors' => true,
        'invalid' => true,
        'patchable' => true,
        'entityFieldMetadata' => true,
        'patchableWildcardOverridden' => true,
        'registryAlias' => true,
        'hasBeenVisited' => true,
        'requireFieldPresence' => true,
        'restrictedProperties' => true,
    ];

    /**
     * Magic getter to access fields that have been set in this entity
     *
     * @param string $field Name of the field to access
     */
    public function &__get(string $field): mixed
    {
        return $this->getRequiredOrFail($field, $this->requireFieldPresence);
    }

    /**
     * Magic setter to add or edit a field in this entity
     *
     * @param string $field The name of the field to set
     * @param mixed $value The value to set to the field
     */
    public function __set(string $field, mixed $value): void
    {
        $this->set($field, $value);
    }

    /**
     * Returns whether this entity contains a field named $field
     * and is not set to null.
     *
     * @param string $field The field to check.
     */
    public function __isset(string $field): bool
    {
        return $this->has($field) && $this->get($field) !== null;
    }

    /**
     * Removes a field from this entity
     *
     * @param string $field The field to unset
     */
    public function __unset(string $field): void
    {
        $this->unset($field);
    }

    /**
     * Sets a single field inside this entity.
     *
     * ### Example:
     *
     * ```
     * $entity->set('name', 'Andrew');
     * ```
     *
     * Some times it is handy to bypass setter functions in this entity when assigning
     * fields. You can achieve this by disabling the `setter` option using the
     * `$options` parameter:
     *
     * ```
     * $entity->set('name', 'Andrew', ['setter' => false]);
     * ```
     *
     * You can use the `asOriginal` option to set the given field as original, if it wasn't
     * present when the entity was instantiated.
     *
     * ```
     * $entity = new Entity(['name' => 'andrew', 'id' => 1]);
     *
     * $entity->set('phone_number', '555-0134');
     * print_r($entity->getOriginalFields()) // prints ['name', 'id']
     *
     * $entity->set('phone_number', '555-0134', ['asOriginal' => true]);
     * print_r($entity->getOriginalFields()) // prints ['name', 'id', 'phone_number']
     * ```
     *
     * @param string $field The name of field to set.
     * @param mixed $value The value to set to the field.
     * @param array<string, mixed> $options Options to be used for setting the field. Allowed option
     * keys are `setter`, `guard` and `asOriginal`
     * @return $this
     * @throws \InvalidArgumentException when an empty field name is provided
     */
    public function set(string $field, mixed $value, array $options = []): static
    {
        $options += ['guard' => false];

        return $this->patch([$field => $value], $options);
    }

    /**
     * Patch (mass-assign) multiple fields to this entity.
     *
     * ### Example:
     *
     * ```
     * $entity->patch(['name' => 'andrew', 'id' => 1]);
     * echo $entity->name // prints andrew
     * echo $entity->id // prints 1
     * ```
     *
     * Some times it is handy to bypass setter functions in this entity when assigning
     * fields. You can achieve this by disabling the `setter` option using the
     * `$options` parameter:
     *
     * ```
     * $entity->patch(['name' => 'Andrew', 'id' => 1], ['setter' => false]);
     * ```
     *
     * Mass assignment should be treated carefully when accepting user input, by default
     * entities will guard all fields when fields are assigned in bulk. You can disable
     * the guarding for a single set call with the `guard` option:
     *
     * ```
     * $entity->patch(['name' => 'Andrew', 'id' => 1], ['guard' => false]);
     * ```
     *
     * You can use the `asOriginal` option to set the given field as original, if it wasn't
     * present when the entity was instantiated.
     *
     * ```
     * $entity = new Entity(['name' => 'andrew', 'id' => 1]);
     *
     * $entity->patch(['phone_number' => '555-0134']);
     * print_r($entity->getOriginalFields()) // prints ['name', 'id']
     *
     * $entity->patch(['phone_number' => '555-0134'], ['asOriginal' => true]);
     * print_r($entity->getOriginalFields()) // prints ['name', 'id', 'phone_number']
     * ```
     *
     * @param array<string, mixed> $values Map of fields with their respective values.
     * @param array{setter?: bool, guard?: bool, asOriginal?: bool} $options Options to be used for setting the field.
     * @return $this
     * @throws \InvalidArgumentException
     */
    public function patch(array $values, array $options = []): static
    {
        $options += ['setter' => true, 'guard' => true, 'asOriginal' => false];
        $asOriginal = $options['asOriginal'];

        if ($asOriginal) {
            $this->setOriginalField(array_keys($values));
        }

        $useSetter = $options['setter'];

        foreach ($values as $name => $value) {
            $name = (string)$name;
            if ($name === '') {
                throw new InvalidArgumentException('Cannot set an empty field');
            }

            if ($options['guard'] && !$this->isPatchable($name)) {
                continue;
            }

            $isDynamic = array_key_exists($name, $this->dynamicFields);
            $ref = $isDynamic ? null : static::getReflectionProperty($name);

            if ($asOriginal || $this->isModified($name, $value)) {
                $this->setDirty($name, true);
            } elseif ($isDynamic || !$ref || $value !== null) {
                continue;
            }

            if ($useSetter) {
                $setter = static::accessor($name, 'set');
                if ($setter) {
                    $value = $this->{$setter}($value);
                }
            }

            if (
                $this->isOriginalField($name) &&
                !array_key_exists($name, $this->original) &&
                ($isDynamic || isset($this->assignedProps[$name]))
            ) {
                /** @phpstan-ignore-next-line method.nonObject */
                $existing = $isDynamic ? $this->dynamicFields[$name] : $ref->getRawValue($this);
                if ($value !== $existing) {
                    $this->original[$name] = $existing;
                }
            }

            if ($useSetter) {
                if ($ref) {
                    $this->{$name} = $value;
                } else {
                    $this->dynamicFields[$name] = $value;
                }
            } elseif ($ref) {
                $ref->setRawValue($this, $value);
            } else {
                $this->dynamicFields[$name] = $value;
            }

            if ($ref) {
                $this->assignedProps[$name] = true;
            }
        }

        return $this;
    }

    /**
     * Check if the provided value is same as existing value for a field.
     *
     * This check is used to determine if a field should be set as dirty or not.
     * It will return `false` for scalar values and objects which haven't changed.
     * For arrays `true` will be returned always because the original/updated list
     * could contain references to the same objects, even though those objects
     * may have changed internally.
     *
     * @param string $field The field to check.
     */
    protected function isModified(string $field, mixed $value): bool
    {
        if (array_key_exists($field, $this->dynamicFields)) {
            $existing = $this->dynamicFields[$field];
        } else {
            $ref = static::getReflectionProperty($field);
            if (!$ref || !$ref->isInitialized($this)) {
                return true;
            }
            $existing = $ref->getRawValue($this);
        }

        if (($value === null || is_scalar($value)) && $existing === $value) {
            return false;
        }

        if (
            is_object($value)
            && is_object($existing)
            && !($value instanceof EntityInterface)
            && $existing == $value
        ) {
            return false;
        }

        return true;
    }

    /**
     * Returns the value of a field by name
     *
     * @param string $field the name of the field to retrieve
     * @throws \InvalidArgumentException if an empty field name is passed
     * @throws \Cake\Datasource\Exception\MissingPropertyException when field does not exist and requireFieldPresence is enabled
     */
    public function &get(string $field): mixed
    {
        return $this->getRequiredOrFail($field, false);
    }

    /**
     * Get field with option for requireFieldPresence.
     *
     * Note: The returned value might be null if the field is set to null.
     *
     * @param string $field the name of the field to retrieve
     * @param bool $requireFieldPresence Whether to throw an exception if the field is not present
     * @throws \InvalidArgumentException if an empty field name is passed
     * @throws \Cake\Datasource\Exception\MissingPropertyException If property does not exist and $requireFieldPresence
     */
    public function &getRequiredOrFail(string $field, bool $requireFieldPresence = true): mixed
    {
        if ($field === '') {
            throw new InvalidArgumentException('Cannot get an empty field');
        }

        $value = null;
        $fieldIsPresent = false;

        if (array_key_exists($field, $this->dynamicFields)) {
            $fieldIsPresent = true;
            $value = &$this->dynamicFields[$field];
        } elseif ($this->propertyExists($field)) {
            $fieldIsPresent = true;
            $value = $this->{$field} ?? null;
        }

        $method = static::accessor($field, 'get');
        if ($method) {
            // Must be variable before returning: Only variable references should be returned by reference.
            $result = $this->{$method}($value);

            return $result;
        }

        if (!$fieldIsPresent && $requireFieldPresence) {
            throw new MissingPropertyException([
                'property' => $field,
                'entity' => $this::class,
            ]);
        }

        return $value;
    }

    /**
     * Enable/disable field presence check when accessing a property.
     *
     * If enabled an exception will be thrown when trying to access a non-existent property.
     *
     * @param bool $value `true` to enable, `false` to disable.
     */
    public function requireFieldPresence(bool $value = true): void
    {
        $this->requireFieldPresence = $value;
    }

    /**
     * Returns whether a field has an original value
     */
    public function hasOriginal(string $field): bool
    {
        return array_key_exists($field, $this->original);
    }

    /**
     * Returns the value of an original field by name
     *
     * @param string $field the name of the field for which original value is retrieved.
     * @param bool $allowFallback whether to allow falling back to the current field value if no original exists
     * @throws \InvalidArgumentException if an empty field name is passed or if the field has no original value and $allowFallback is false
     */
    public function getOriginal(string $field, bool $allowFallback = true): mixed
    {
        if ($field === '') {
            throw new InvalidArgumentException('Cannot get an empty field');
        }
        if (array_key_exists($field, $this->original)) {
            return $this->original[$field];
        }

        if (!$allowFallback) {
            throw new InvalidArgumentException(sprintf('Cannot retrieve original value for field `%s`', $field));
        }

        return $this->get($field);
    }

    /**
     * Gets all original values of the entity.
     *
     * @return array<string, mixed>
     */
    public function getOriginalValues(): array
    {
        $originals = $this->original;
        foreach ($this->initializedFieldNames() as $key) {
            if (
                !array_key_exists((string)$key, $originals) &&
                $this->isOriginalField($key)
            ) {
                $originals[$key] = $this->getRawValue($key);
            }
        }

        return $originals;
    }

    /**
     * Returns whether this entity contains a field named $field.
     *
     * It will return `true` even for fields set to `null`.
     *
     * ### Example:
     *
     * ```
     * $entity = new Entity(['id' => 1, 'name' => null]);
     * $entity->has('id'); // true
     * $entity->has('name'); // true
     * $entity->has('last_name'); // false
     * ```
     *
     * You can check multiple fields by passing an array:
     *
     * ```
     * $entity->has(['name', 'last_name']);
     * ```
     *
     * When checking multiple fields all fields must have a value (even `null`)
     * present for the method to return `true`.
     *
     * @param array<string>|string $field The field or fields to check.
     */
    public function has(array|string $field): bool
    {
        return array_all((array)$field, function ($prop) {
            if (array_key_exists($prop, $this->dynamicFields) || isset($this->assignedProps[$prop])) {
                return true;
            }

            $rp = static::getReflectionProperty($prop);
            if ($rp && $rp->isInitialized($this)) {
                return true;
            }

            return (bool)static::accessor($prop, 'get');
        });
    }

    /**
     * Checks that a field has a value.
     *
     * This method will return true for
     *
     * - Non-empty strings
     * - Non-empty arrays
     * - Any object
     * - Integer, even `0`
     * - Float, even 0.0
     * - Boolean, both `true` and `false`
     *
     * and false in all other cases.
     *
     * @param string $field The field to check.
     */
    public function hasValue(string $field): bool
    {
        $value = $this->get($field);

        return !in_array($value, [null, [], ''], true);
    }

    /**
     * Removes a field or list of fields from this entity
     *
     * ### Examples:
     *
     * ```
     * $entity->unset('name');
     * $entity->unset(['name', 'last_name']);
     * ```
     *
     * @param array<string>|string $field The field to unset.
     * @return $this
     */
    public function unset(array|string $field): static
    {
        foreach ((array)$field as $p) {
            unset($this->dynamicFields[$p], $this->dirty[$p], $this->assignedProps[$p]);
            if ($this->propertyExists($p)) {
                unset($this->{$p});
            }
        }

        return $this;
    }

    /**
     * Sets hidden fields, replacing attribute defaults unless merging is requested.
     *
     * @param array<string> $fields An array of fields to hide from array exports.
     * @param bool $merge Merge the new fields with the existing. By default false.
     * @return $this
     */
    public function setHidden(array $fields, bool $merge = false): static
    {
        if ($merge) {
            $fields = array_merge($this->resolveHiddenFields(), $fields);
            $fields = array_unique($fields);
        }

        $this->hidden = $fields;
        $this->hiddenFieldsOverridden = static::getEntityFieldMetadata()['hidden'] !== [];

        return $this;
    }

    /**
     * Gets the hidden fields.
     *
     * @return array<string>
     */
    public function getHidden(): array
    {
        return $this->resolveHiddenFields();
    }

    /**
     * Combine the configured hidden fields with attribute defaults for this instance.
     *
     * @return array<string>
     */
    private function resolveHiddenFields(): array
    {
        if ($this->hiddenFieldsOverridden) {
            return $this->hidden;
        }

        $fields = static::getEntityFieldMetadata()['hidden'];

        return $fields === [] ? $this->hidden : array_unique(array_merge($this->hidden, $fields));
    }

    /**
     * Sets the virtual fields on this entity.
     *
     * @param array<string> $fields An array of fields to treat as virtual.
     * @param bool $merge Merge the new fields with the existing. By default false.
     * @return $this
     */
    public function setVirtual(array $fields, bool $merge = false): static
    {
        if ($merge) {
            $fields = array_merge($this->virtual, $fields);
            $this->virtual = array_unique($fields);

            return $this;
        }

        $this->virtual = $fields;

        return $this;
    }

    /**
     * Gets the virtual fields on this entity.
     *
     * @return array<string>
     */
    public function getVirtual(): array
    {
        return $this->virtual;
    }

    /**
     * Gets the list of visible fields.
     *
     * The list of visible fields is all standard fields
     * plus virtual fields minus hidden fields.
     *
     * @return array<string> A list of fields that are 'visible' in all
     *     representations.
     */
    public function getVisible(): array
    {
        $fields = array_merge($this->initializedFieldNames(), $this->virtual);

        return array_values(array_diff($fields, $this->resolveHiddenFields()));
    }

    /**
     * Returns an array with all the fields that have been set
     * to this entity
     *
     * This method will recursively transform entities assigned to fields
     * into arrays as well.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $result = [];
        foreach ($this->getVisible() as $field) {
            $value = $this->get($field);
            if (is_array($value)) {
                $result[$field] = [];
                foreach ($value as $k => $entity) {
                    if ($entity instanceof EntityInterface) {
                        $result[$field][$k] = $entity->toArray();
                    } else {
                        $result[$field][$k] = $entity;
                    }
                }
            } elseif ($value instanceof EntityInterface) {
                $result[$field] = $value->toArray();
            } else {
                $result[$field] = $value;
            }
        }

        return $result;
    }

    /**
     * Returns the fields that will be serialized as JSON
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->extract($this->getVisible());
    }

    /**
     * Implements isset($entity);
     *
     * @param string $offset The offset to check.
     * @return bool Success
     */
    public function offsetExists(mixed $offset): bool
    {
        return $this->__isset($offset);
    }

    /**
     * Implements $entity[$offset];
     *
     * @param string $offset The offset to get.
     */
    public function &offsetGet(mixed $offset): mixed
    {
        return $this->get($offset);
    }

    /**
     * Implements $entity[$offset] = $value;
     *
     * @param string $offset The offset to set.
     * @param mixed $value The value to set.
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->set($offset, $value);
    }

    /**
     * Implements unset($result[$offset]);
     *
     * @param string $offset The offset to remove.
     */
    public function offsetUnset(mixed $offset): void
    {
        $this->unset($offset);
    }

    /**
     * Fetch accessor method name
     * Accessor methods (available or not) are cached in $accessors
     *
     * @param string $property the field name to derive getter name from
     * @param string $type the accessor type ('get' or 'set')
     * @return string method name or empty string (no method available)
     */
    protected static function accessor(string $property, string $type): string
    {
        $class = static::class;

        if (isset(static::$accessors[$class][$type][$property])) {
            return static::$accessors[$class][$type][$property];
        }

        if (isset(static::$accessors[$class])) {
            return static::$accessors[$class][$type][$property] = '';
        }

        if (static::class === self::class) {
            return '';
        }

        foreach (get_class_methods($class) as $method) {
            $prefix = substr($method, 1, 3);
            if (!str_starts_with($method, '_') || ($prefix !== 'get' && $prefix !== 'set')) {
                continue;
            }
            $field = lcfirst(substr($method, 4));
            $snakeField = Inflector::underscore($field);
            $titleField = ucfirst($field);
            static::$accessors[$class][$prefix][$snakeField] = $method;
            static::$accessors[$class][$prefix][$field] = $method;
            static::$accessors[$class][$prefix][$titleField] = $method;
        }

        static::$accessors[$class][$type][$property] ??= '';

        return static::$accessors[$class][$type][$property];
    }

    /**
     * Returns an array with the requested fields
     * stored in this entity, indexed by field name
     *
     * @param array<string> $fields list of fields to be returned
     * @param bool $onlyDirty Return the requested field only if it is dirty
     * @return array<string, mixed>
     */
    public function extract(array $fields, bool $onlyDirty = false): array
    {
        $result = [];
        foreach ($fields as $field) {
            if (!$onlyDirty || $this->isDirty($field)) {
                $result[$field] = $this->has($field) ? $this->get($field) : null;
            }
        }

        return $result;
    }

    /**
     * Returns an array with the requested original fields
     * stored in this entity, indexed by field name, if they exist.
     *
     * Fields that are unchanged from their original value will be included in the
     * return of this method.
     *
     * @param array<string> $fields List of fields to be returned
     * @return array<string, mixed>
     */
    public function extractOriginal(array $fields): array
    {
        $result = [];
        foreach ($fields as $field) {
            if ($this->hasOriginal($field)) {
                $result[$field] = $this->getOriginal($field);
            } elseif ($this->isOriginalField($field)) {
                $result[$field] = $this->get($field);
            }
        }

        return $result;
    }

    /**
     * Returns an array with only the original fields
     * stored in this entity, indexed by field name, if they exist.
     *
     * This method will only return fields that have been modified since
     * the entity was built. Unchanged fields will be omitted.
     *
     * @param array<string> $fields List of fields to be returned
     * @return array<string, mixed>
     */
    public function extractOriginalChanged(array $fields): array
    {
        $result = [];
        foreach ($fields as $field) {
            if (!$this->hasOriginal($field)) {
                continue;
            }

            $original = $this->getOriginal($field);
            if ($original !== $this->get($field)) {
                $result[$field] = $original;
            }
        }

        return $result;
    }

    /**
     * Returns whether a field is an original one
     */
    public function isOriginalField(string $name): bool
    {
        return isset($this->originalFields[$name]);
    }

    /**
     * Returns an array of original fields.
     * Original fields are those that the entity was initialized with.
     *
     * @return array<string>
     */
    public function getOriginalFields(): array
    {
        return array_values($this->originalFields);
    }

    /**
     * Sets the given field or a list of fields to as original.
     * Normally there is no need to call this method manually.
     *
     * @param array<string>|string $field the name of a field or a list of fields to set as original
     * @return $this
     */
    protected function setOriginalField(string|array $field, bool $merge = true): static
    {
        $field = (array)$field;
        $field = array_combine($field, $field);

        if ($merge) {
            $this->originalFields += $field;

            return $this;
        }

        $this->originalFields = $field;

        return $this;
    }

    /**
     * Sets the dirty status of a single field.
     *
     * @param string $field the field to set or check status for
     * @param bool $isDirty true means the field was changed, false means
     * it was not changed. Defaults to true.
     * @return $this
     */
    public function setDirty(string $field, bool $isDirty = true): static
    {
        if ($isDirty) {
            $this->dirty[$field] = true;
            unset($this->errors[$field], $this->invalid[$field]);

            return $this;
        }

        $this->setOriginalField($field);
        unset($this->dirty[$field], $this->original[$field]);

        return $this;
    }

    /**
     * Checks if the entity is dirty or if a single field of it is dirty.
     *
     * @param string|null $field The field to check the status for. Null for the whole entity.
     * @return bool Whether the field was changed or not
     */
    public function isDirty(?string $field = null): bool
    {
        return $field === null
            ? $this->dirty !== []
            : isset($this->dirty[$field]);
    }

    /**
     * Gets the dirty fields.
     *
     * @return array<string>
     */
    public function getDirty(): array
    {
        return array_keys($this->dirty);
    }

    /**
     * Sets the entire entity as clean, which means that it will appear as
     * no fields being modified or added at all. This is an useful call
     * for an initial object hydration
     */
    public function clean(): void
    {
        $this->dirty = [];
        $this->errors = [];
        $this->invalid = [];
        $this->original = [];
        $this->setOriginalField($this->initializedFieldNames(), false);
    }

    /**
     * Set the status of this entity.
     *
     * Using `true` means that the entity has not been persisted in the database,
     * `false` that it already is.
     *
     * @param bool $new Indicate whether this entity has been persisted.
     * @return $this
     */
    public function setNew(bool $new): static
    {
        if ($new) {
            foreach ($this->initializedFieldNames() as $k) {
                $this->dirty[$k] = true;
            }
        }

        $this->new = $new;

        return $this;
    }

    /**
     * Returns whether this entity has already been persisted.
     *
     * @return bool Whether the entity has been persisted.
     */
    public function isNew(): bool
    {
        return $this->new;
    }

    /**
     * Returns whether this entity has errors.
     *
     * @param bool $includeNested true will check nested entities for hasErrors()
     */
    public function hasErrors(bool $includeNested = true): bool
    {
        if ($this->hasBeenVisited) {
            // While recursing through entities, each entity should only be visited once. See https://github.com/cakephp/cakephp/issues/17318
            return false;
        }

        if (Hash::filter($this->errors)) {
            return true;
        }

        if (!$includeNested) {
            return false;
        }

        $this->hasBeenVisited = true;
        try {
            foreach ($this->initializedFieldNames() as $field) {
                $value = $this->getRawValue($field);

                if ($this->readHasErrors($value)) {
                    return true;
                }
            }
        } finally {
            $this->hasBeenVisited = false;
        }

        return false;
    }

    /**
     * Returns all validation errors.
     */
    public function getErrors(): array
    {
        if ($this->hasBeenVisited) {
            // While recursing through entities, each entity should only be visited once. See https://github.com/cakephp/cakephp/issues/17318
            return [];
        }

        $diff = array_diff($this->initializedFieldNames(), array_keys($this->errors));
        $values = [];
        foreach ($diff as $field) {
            $values[$field] = $this->getRawValue($field);
        }

        $this->hasBeenVisited = true;
        try {
            $errors = $this->errors + new Collection($values)
                ->filter(function ($value): bool {
                    return is_array($value) || $value instanceof EntityInterface;
                })
                ->map(function ($value) {
                    // @mago-expect lint:prefer-first-class-callable
                    return $this->readError($value);
                })
                ->filter()
                ->toArray();
        } finally {
            $this->hasBeenVisited = false;
        }

        return $errors;
    }

    /**
     * Returns validation errors of a field
     *
     * @param string $field Field name to get the errors from
     */
    public function getError(string $field): array
    {
        return $this->errors[$field] ?? $this->nestedErrors($field);
    }

    /**
     * Sets error messages to the entity
     *
     * ## Example
     *
     * ```
     * // Sets the error messages for multiple fields at once
     * $entity->setErrors(['salary' => ['message'], 'name' => ['another message']]);
     * ```
     *
     * @param array $errors The array of errors to set.
     * @param bool $overwrite Whether to overwrite pre-existing errors for $fields
     * @return $this
     */
    public function setErrors(array $errors, bool $overwrite = false): static
    {
        if ($overwrite) {
            foreach ($errors as $f => $error) {
                $this->errors[$f] = (array)$error;
            }

            return $this;
        }

        foreach ($errors as $f => $error) {
            $this->errors += [$f => []];

            // String messages are appended to the list,
            // while more complex error structures need their
            // keys preserved for nested validator.
            if (is_string($error)) {
                $this->errors[$f][] = $error;
            } else {
                foreach ($error as $k => $v) {
                    $this->errors[$f][$k] = $v;
                }
            }
        }

        return $this;
    }

    /**
     * Sets errors for a single field
     *
     * ### Example
     *
     * ```
     * // Sets the error messages for a single field
     * $entity->setError('salary', ['must be numeric', 'must be a positive number']);
     * ```
     *
     * @param string $field The field to get errors for, or the array of errors to set.
     * @param array|string $errors The errors to be set for $field
     * @param bool $overwrite Whether to overwrite pre-existing errors for $field
     * @return $this
     */
    public function setError(string $field, array|string $errors, bool $overwrite = false): static
    {
        if (is_string($errors)) {
            $errors = [$errors];
        }

        // Handle dotted field paths by creating nested error structure
        if (str_contains($field, '.')) {
            $nested = Hash::insert([], $field, $errors);

            return $this->setErrors($nested, $overwrite);
        }

        return $this->setErrors([$field => $errors], $overwrite);
    }

    /**
     * Auxiliary method for getting errors in nested entities
     *
     * @param string $field the field in this entity to check for errors
     * @return array Errors in nested entity if any
     */
    protected function nestedErrors(string $field): array
    {
        // Only one path element, check for nested entity with error.
        if (!str_contains($field, '.')) {
            if (!$this->has($field)) {
                return [];
            }

            $entity = $this->get($field);
            if ($entity instanceof EntityInterface || is_iterable($entity)) {
                return $this->readError($entity);
            }

            return [];
        }
        // Try reading the errors data with field as a simple path
        $error = Hash::get($this->errors, $field);
        if ($error !== null) {
            return $error;
        }
        $path = explode('.', $field);

        // Traverse down the related entities/arrays for
        // the relevant entity.
        $entity = $this;
        $len = count($path);
        while ($len) {
            /** @var string $part */
            $part = array_shift($path);
            $len = count($path);
            $val = null;
            if ($entity instanceof EntityInterface) {
                if ($entity->has($part)) {
                    $val = $entity->get($part);
                }
            } elseif (is_array($entity)) {
                $val = $entity[$part] ?? false;
            }

            if (
                is_iterable($val) ||
                $val instanceof EntityInterface
            ) {
                $entity = $val;
            } else {
                $path[] = $part;
                break;
            }
        }
        if (count($path) <= 1) {
            return $this->readError($entity, array_last($path));
        }

        return [];
    }

    /**
     * Reads if there are errors for one or many objects.
     *
     * @param \Cake\Datasource\EntityInterface|array $object The object to read errors from.
     */
    protected function readHasErrors(mixed $object): bool
    {
        if ($object instanceof EntityInterface && $object->hasErrors()) {
            return true;
        }

        if (is_array($object)) {
            foreach ($object as $value) {
                if ($this->readHasErrors($value)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Read the error(s) from one or many objects.
     *
     * @param \Cake\Datasource\EntityInterface|iterable $object The object to read errors from.
     * @param string|null $path The field name for errors.
     */
    protected function readError(EntityInterface|iterable $object, ?string $path = null): array
    {
        if ($path !== null && $object instanceof EntityInterface) {
            return $object->getError($path);
        }
        if ($object instanceof EntityInterface) {
            return $object->getErrors();
        }

        $array = array_map(function ($val) {
            if ($val instanceof EntityInterface) {
                return $val->getErrors();
            }
        }, (array)$object);

        return array_filter($array);
    }

    /**
     * Get a list of invalid fields and their data for errors upon validation/patching
     *
     * @return array<string, mixed>
     */
    public function getInvalid(): array
    {
        return $this->invalid;
    }

    /**
     * Get a single value of an invalid field. Returns null if not set.
     *
     * @param string $field The name of the field.
     */
    public function getInvalidField(string $field): mixed
    {
        return $this->invalid[$field] ?? null;
    }

    /**
     * Set fields as invalid and not patchable into the entity.
     *
     * This is useful for batch operations when one needs to get the original value for an error message after patching.
     * This value could not be patched into the entity and is simply copied into the _invalid property for debugging
     * purposes or to be able to log it away.
     *
     * @param array<string, mixed> $fields The values to set.
     * @param bool $overwrite Whether to overwrite pre-existing values for $field.
     * @return $this
     */
    public function setInvalid(array $fields, bool $overwrite = false): static
    {
        foreach ($fields as $field => $value) {
            if ($overwrite) {
                $this->invalid[$field] = $value;
                continue;
            }
            $this->invalid += [$field => $value];
        }

        return $this;
    }

    /**
     * Sets a field as invalid and not patchable into the entity.
     *
     * @param string $field The value to set.
     * @param mixed $value The invalid value to be set for $field.
     * @return $this
     */
    public function setInvalidField(string $field, mixed $value): static
    {
        $this->invalid[$field] = $value;

        return $this;
    }

    /**
     * Stores whether a field value can be changed or set in this entity.
     * The special field `*` can also be marked as patchable or protected, meaning
     * that any other field specified before will take its value. For example
     * `$entity->setPatchable('*', true)` means that any field not specified already
     * will be patchable by default.
     *
     * You can also call this method with an array of fields, in which case they
     * will each take the accessibility value specified in the second argument.
     *
     * ### Example:
     *
     * ```
     * $entity->setPatchable('id', true); // Mark id as not protected
     * $entity->setPatchable('author_id', false); // Mark author_id as protected
     * $entity->setPatchable(['id', 'user_id'], true); // Mark both fields as patchable
     * $entity->setPatchable('*', false); // Mark all fields as protected
     * ```
     *
     * @param array<string>|string $field Single or list of fields to change its accessibility
     * @param bool $set True marks the field as patchable, false will
     * mark it as protected.
     * @return $this
     */
    public function setPatchable(array|string $field, bool $set): static
    {
        $fields = (array)$field;
        if (in_array('*', $fields, true) && static::getEntityFieldMetadata()['suppressDefaultWildcard']) {
            $this->patchableWildcardOverridden = true;
        }

        if ($field === '*') {
            $this->patchable = array_map(fn() => $set, $this->resolvePatchableMap());
            $this->patchable['*'] = $set;

            return $this;
        }

        foreach ($fields as $prop) {
            $this->patchable[$prop] = $set;
        }

        return $this;
    }

    /**
     * Returns the patchable configuration for this entity.
     * The `*` wildcard refers to all fields.
     *
     * @return array<string, bool>
     */
    public function getPatchable(): array
    {
        return $this->resolvePatchableMap();
    }

    /**
     * Checks if a field can be patched
     *
     * ### Example:
     *
     * ```
     * $entity->isPatchable('id'); // Returns whether it can be set or not
     * ```
     *
     * @param string $field Field name to check
     */
    public function isPatchable(string $field): bool
    {
        if ($field !== '*' && isset($this->patchable[$field])) {
            return $this->patchable[$field];
        }

        $metadata = static::getEntityFieldMetadata();

        return $metadata['patchable'][$field]
            ?? $this->getPatchableWildcard($metadata['suppressDefaultWildcard'])
            ?? false;
    }

    /**
     * Combine the class declarations and instance overrides for guarded writes.
     *
     * @return array<string, bool>
     */
    protected function resolvePatchableMap(): array
    {
        $metadata = static::getEntityFieldMetadata();
        $patchable = $this->patchable;
        if ($this->getPatchableWildcard($metadata['suppressDefaultWildcard']) === null) {
            unset($patchable['*']);
        }

        return $patchable + $metadata['patchable'];
    }

    /**
     * Get the effective wildcard for this instance, or null when absent.
     *
     * @param bool $suppressDefaultWildcard Whether attributes suppress the inherited wildcard.
     */
    protected function getPatchableWildcard(bool $suppressDefaultWildcard): ?bool
    {
        $wildcard = $this->patchable['*'] ?? null;
        if ($wildcard === true && $suppressDefaultWildcard && !$this->patchableWildcardOverridden) {
            return null;
        }

        return $wildcard;
    }

    /**
     * Resolve attribute defaults for the fields of the concrete entity class.
     *
     * @return array{patchable: array<string, bool>, suppressDefaultWildcard: bool, hidden: list<string>}
     */
    protected static function getEntityFieldMetadata(): array
    {
        $class = static::class;
        if (isset(static::$entityFieldMetadata[$class])) {
            return static::$entityFieldMetadata[$class];
        }

        $allowed = [];
        $guarded = [];
        $hidden = [];
        foreach (PropertyMetadataFactory::forClass($class) as $field => $declarations) {
            if (isset(static::$restrictedProperties[$field])) {
                continue;
            }

            foreach ($declarations as $property) {
                if ($property->isPrivate() && $property->getDeclaringClass()->name !== $class) {
                    continue;
                }

                if ($property->getAttributes(Patchable::class) !== []) {
                    $allowed[$field] = true;
                }
                if ($property->getAttributes(Guarded::class) !== []) {
                    $guarded[$field] = false;
                }
                if ($property->getAttributes(Hidden::class) !== []) {
                    $hidden[$field] = true;
                }
            }
        }

        return static::$entityFieldMetadata[$class] = [
            'patchable' => $guarded + $allowed,
            'suppressDefaultWildcard' => $allowed !== []
                && new ReflectionProperty($class, 'patchable')->getDeclaringClass()->name === self::class,
            'hidden' => array_keys($hidden),
        ];
    }

    /**
     * Returns the alias of the repository from which this entity came from.
     */
    public function getSource(): string
    {
        return $this->registryAlias;
    }

    /**
     * Sets the source alias
     *
     * @param string $alias the alias of the repository
     * @return $this
     */
    public function setSource(string $alias): static
    {
        $this->registryAlias = $alias;

        return $this;
    }

    /**
     * Checks if a property exists and is not restricted.
     *
     * @param string $field The field name to check.
     */
    protected function propertyExists(string $field): bool
    {
        return (bool)static::getReflectionProperty($field);
    }

    /**
     * Get cached ReflectionProperty for a concrete field property.
     *
     * Returns false if the property doesn't exist, is a restricted
     * (infrastructure) property, or is static. Using false as the
     * negative-cache sentinel allows isset() to serve both cache hit
     * types with a single lookup.
     *
     * Reuse property declarations once the entity's attribute metadata is loaded.
     *
     * @param string $field The field name.
     */
    protected static function getReflectionProperty(string $field): ReflectionProperty|false
    {
        $class = static::class;

        if (isset(static::$reflectionCache[$class][$field])) {
            return static::$reflectionCache[$class][$field];
        }

        if (isset(static::$restrictedProperties[$field])) {
            return static::$reflectionCache[$class][$field] = false;
        }

        if (isset(static::$entityFieldMetadata[$class])) {
            $ref = PropertyMetadataFactory::forClass($class)[$field][0] ?? null;
            if ($ref === null || ($ref->isPrivate() && $ref->getDeclaringClass()->name !== $class)) {
                return static::$reflectionCache[$class][$field] = false;
            }

            return static::$reflectionCache[$class][$field] = $ref;
        }

        if (!property_exists($class, $field)) {
            return static::$reflectionCache[$class][$field] = false;
        }

        $ref = new ReflectionProperty($class, $field);

        return static::$reflectionCache[$class][$field] = $ref->isStatic() ? false : $ref;
    }

    /**
     * Set a property's raw value, bypassing any property hooks.
     *
     * Uses ReflectionProperty::setRawValue() to avoid triggering `set` hooks.
     * Falls back to $dynamicFields for fields without a concrete property.
     *
     * @param string $field The field name.
     * @param mixed $value The value to set.
     */
    protected function setRawValue(string $field, mixed $value): void
    {
        if (array_key_exists($field, $this->dynamicFields)) {
            $this->dynamicFields[$field] = $value;

            return;
        }

        $ref = static::getReflectionProperty($field);

        if (!$ref) {
            $this->dynamicFields[$field] = $value;

            return;
        }

        $ref->setRawValue($this, $value);
    }

    /**
     * Get a property's raw value, bypassing any property `get` hooks.
     *
     * Falls back to $dynamicFields for fields without a concrete property.
     *
     * @param string $field The field name.
     */
    protected function getRawValue(string $field): mixed
    {
        if (array_key_exists($field, $this->dynamicFields)) {
            return $this->dynamicFields[$field];
        }

        $ref = static::getReflectionProperty($field);

        if (!$ref) {
            return null;
        }

        try {
            return $ref->getRawValue($this);
        } catch (Error) {
            // Virtual properties without backing storage cannot be read raw.
            // Fall back to the hooked read.
            return $this->{$field};
        }
    }

    /**
     * Names of all fields that currently hold a value assigned through the
     * entity API.
     *
     * @return list<string>
     */
    protected function initializedFieldNames(): array
    {
        /** @var list<string> $names */
        $names = [];

        foreach ($this->dynamicFields as $name => $_) {
            $names[] = (string)$name;
        }

        foreach ($this->assignedProps as $name => $_) {
            $names[] = $name;
        }

        return $names;
    }

    /**
     * Clear the reflection cache.
     *
     * Useful for testing where entity classes may be dynamically defined.
     */
    public static function clearReflectionCache(): void
    {
        static::$entityFieldMetadata = [];
        static::$reflectionCache = [];
    }

    /**
     * Returns an array that can be used to describe the internal state of this
     * object.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $fields = [];
        foreach ($this->initializedFieldNames() as $field) {
            $fields[$field] = $this->getRawValue($field);
        }
        $fields += $this->dynamicFields;

        foreach ($this->virtual as $field) {
            $fields[$field] = $this->{$field};
        }

        return $fields + [
            '[new]' => $this->isNew(),
            '[patchable]' => $this->resolvePatchableMap(),
            '[dirty]' => $this->dirty,
            '[original]' => $this->original,
            '[originalFields]' => array_values($this->originalFields),
            '[virtual]' => $this->virtual,
            '[hasErrors]' => $this->hasErrors(),
            '[errors]' => $this->errors,
            '[invalid]' => $this->invalid,
            '[repository]' => $this->registryAlias,
        ];
    }
}
