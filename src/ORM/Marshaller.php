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

use ArrayObject;
use Cake\Collection\Collection;
use Cake\Core\Reflection\PropertyMetadataFactory;
use Cake\Database\Expression\QueryExpression;
use Cake\Database\Expression\TupleComparison;
use Cake\Database\TypeFactory;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\Enum\GuardMode;
use Cake\Datasource\InvalidPropertyInterface;
use Cake\ORM\Association\BelongsToMany;
use Cake\ORM\Attribute\Marshal\NormalizerInterface;
use Cake\Utility\Hash;
use InvalidArgumentException;
use ReflectionAttribute;
use Throwable;

use function Cake\Database\Expression\in;

/**
 * Contains logic to convert array data into entities.
 *
 * Useful when converting request data into entities.
 *
 * @see \Cake\ORM\Table::newEntity()
 * @see \Cake\ORM\Table::newEntities()
 * @see \Cake\ORM\Table::patchEntity()
 * @see \Cake\ORM\Table::patchEntities()
 * @template TEntity of \Cake\Datasource\EntityInterface
 */
class Marshaller
{
    use AssociationsNormalizerTrait;

    /**
     * Cache declarations so each record gets its own invokable objects.
     *
     * @var array<class-string, array<string, list<\ReflectionAttribute<\Cake\ORM\Attribute\Marshal\NormalizerInterface>>>>
     */
    private static array $normalizers = [];

    /**
     * @param \Cake\ORM\Table<array<string, \Cake\ORM\Behavior>, TEntity> $table The table this marshaller is for.
     */
    public function __construct(protected Table $table)
    {
    }

    /**
     * Build the map of property => marshaling callable.
     *
     * @param array $data The data being marshaled.
     * @param array<string, mixed> $options List of options containing the 'associated' key.
     * @throws \InvalidArgumentException When associations do not exist.
     * @return array<string, callable> Map of property names to marshaling callables.
     *   Each callable accepts the value and entity, and returns the marshaled result.
     */
    protected function buildPropertyMap(array $data, array $options): array
    {
        $map = [];
        $schema = $this->table->getSchema();

        // Is a concrete column?
        foreach (array_keys($data) as $prop) {
            $prop = (string)$prop;
            $columnType = $schema->getColumnType($prop);
            if ($columnType) {
                $map[$prop] = TypeFactory::build($columnType)->marshal(...);
            }
        }

        // Map associations
        $options['associated'] ??= [];
        $include = $this->normalizeAssociations($options['associated']);
        foreach ($include as $key => $nested) {
            if (is_int($key) && is_scalar($nested)) {
                $key = $nested;
                $nested = [];
            }

            $stringifiedKey = (string)$key;
            // If the key is not a special field like _ids or _joinData
            // it is a missing association that we should error on.
            if (!$this->table->hasAssociation($stringifiedKey)) {
                if (
                    !str_starts_with($stringifiedKey, '_')
                    && (!isset($options['junctionProperty']) || $options['junctionProperty'] !== $stringifiedKey)
                ) {
                    throw new InvalidArgumentException(sprintf(
                        'Cannot marshal data for `%s` association. It is not associated with `%s`.',
                        $stringifiedKey,
                        $this->table->getAlias(),
                    ));
                }
                continue;
            }
            $assoc = $this->table->getAssociation($stringifiedKey);

            if (isset($options['forceNew'])) {
                $nested['forceNew'] = $options['forceNew'];
            }
            if (isset($options['isMerge'])) {
                $callback = function (
                    $value,
                    EntityInterface $entity,
                ) use (
                    $assoc,
                    $nested,
                ): array|EntityInterface|null {
                    $options = $nested + ['associated' => [], 'association' => $assoc];

                    return $this->mergeAssociation(
                        $this->fieldValue($entity, $assoc->getProperty()),
                        $assoc,
                        $value,
                        $options,
                    );
                };
            } else {
                $callback = function ($value) use ($assoc, $nested): array|EntityInterface|null {
                    $options = $nested + ['associated' => []];

                    return $this->marshalAssociation($assoc, $value, $options);
                };
            }
            $map[$assoc->getProperty()] = $callback;
        }

        $behaviors = $this->table->behaviors();
        foreach ($behaviors->loaded() as $name) {
            $behavior = $behaviors->get($name);
            if ($behavior instanceof PropertyMarshalInterface) {
                $map += $behavior->buildMarshalMap($this, $map, $options);
            }
        }

        return $map;
    }

    /**
     * Hydrate one entity and its associated data.
     *
     * ### Options:
     *
     * - validate: Set to false to disable validation. Can also be a string of the validator ruleset to be applied.
     *   Defaults to true/default.
     * - associated: Associations listed here will be marshaled as well. Defaults to null.
     * - fields: An allowed list of fields to be assigned to the entity. If not present,
     *   the patchable fields list in the entity will be used. Defaults to null.
     * - patchableFields: A list of fields to allow or deny in entity patchable fields. Defaults to null
     * - guard: The `\Cake\Datasource\Enum\GuardMode` for mass assignment. Defaults to `GuardMode::Silent`.
     * - forceNew: When enabled, belongsToMany associations will have 'new' entities created
     *   when primary key values are set, and a record does not already exist. Normally primary key
     *   on missing entities would be ignored. Defaults to false.
     *
     * The above options can be used in each nested `associated` array. In addition to the above
     * options you can also use the `onlyIds` option for HasMany and BelongsToMany associations.
     * When true this option restricts the request data to only be read from `_ids`.
     *
     * ```
     * $result = $marshaller->one($data, [
     *   'associated' => ['Tags' => ['onlyIds' => true]]
     * ]);
     * ```
     *
     * ```
     * $result = $marshaller->one($data, [
     *   'associated' => [
     *     'Tags' => ['patchableFields' => ['*' => true]]
     *   ]
     * ]);
     * ```
     *
     *  ```
     *  $result = $marshaller->one($data, [
     *    'associated' => [
     *      'Tags' => ['DeeperAssoc1', 'DeeperAssoc2']
     *    ]
     *  ]);
     *  ```
     *
     * ```
     * $result = $marshaller->one($data, [
     *   'associated' => ['Tags' => ['_joinData' => ['Users']]]
     * ]);
     * ```
     *
     * @param array<string, mixed> $data The data to hydrate.
     * @param array<string, mixed> $options List of options
     * @return TEntity
     * @see \Cake\ORM\Table::newEntity()
     * @see \Cake\ORM\Entity::$patchable
     */
    public function one(array $data, array $options = []): EntityInterface
    {
        [$data, $options] = $this->prepareDataAndOptions($data, $options);
        $guard = GuardMode::fromOptions($options);

        $primaryKey = (array)$this->table->getPrimaryKey();
        $entity = $this->table->newEmptyEntity();

        if (isset($options['patchableFields'])) {
            foreach ((array)$options['patchableFields'] as $key => $value) {
                $entity->setPatchable($key, $value);
            }
        }

        $normalized = $this->normalizeFields($entity, $data, $options);
        $fieldsToValidate = $options['strictFields'] ? (array)$options['fields'] : [];
        $context = [
            'entity' => $entity,
            'fields' => $fieldsToValidate,
        ];
        $errors = $this->validate($normalized, $options['validate'], true, $context);

        $options['isMerge'] = false;
        $propertyMap = $this->buildPropertyMap($normalized, $options);
        $properties = [];
        /**
         * @var string $key
         */
        foreach ($normalized as $key => $value) {
            if (!empty($errors[$key])) {
                if ($entity instanceof InvalidPropertyInterface) {
                    $entity->setInvalidField($key, $data[$key]);
                }
                continue;
            }

            if ($value === '' && in_array($key, $primaryKey, true)) {
                // Skip marshaling '' for pk fields.
                continue;
            }
            if (isset($propertyMap[$key])) {
                $properties[$key] = $propertyMap[$key]($value, $entity);
            } else {
                $properties[$key] = $value;
            }
        }

        if (isset($options['fields'])) {
            foreach ((array)$options['fields'] as $field) {
                if (array_key_exists((string)$field, $properties)) {
                    $entity->set($field, $properties[$field], ['asOriginal' => true]);
                }
            }
        } else {
            $entity->patch($properties, [
                'asOriginal' => true,
                'guard' => $guard,
            ]);
        }

        // Don't flag clean association entities as
        // dirty so we don't persist empty records.
        foreach ($properties as $field => $value) {
            if ($value instanceof EntityInterface) {
                $entity->setDirty($field, $value->isDirty());
            }
        }

        $entity->setErrors($errors);
        $this->dispatchAfterMarshal($entity, $data, $options);

        return $entity;
    }

    /**
     * Normalize submitted strings eligible for assignment, before validation and type conversion.
     *
     * @param \Cake\Datasource\EntityInterface $entity The destination entity.
     * @param array<string, mixed> $data Input after Model.beforeMarshal.
     * @param array<string, mixed> $options Marshalling options after Model.beforeMarshal.
     * @return array<string, mixed>
     */
    protected function normalizeFields(EntityInterface $entity, array $data, array $options): array
    {
        $class = $entity::class;
        self::$normalizers[$class] ??= self::collectNormalizers($class);
        $normalizers = self::$normalizers[$class];
        if ($normalizers === []) {
            return $data;
        }

        // Keep the input stable for callbacks regardless of property declaration order.
        $normalized = $data;
        $newRecord = $entity->isNew();

        $fields = isset($options['fields']) ? (array)$options['fields'] : null;
        $guardDisabled = ($options['guard'] ?? null) === GuardMode::Disabled;

        // Bulk marshalling has already used the primary key to match records.
        $primaryKey = (array)$this->table->getPrimaryKey();
        foreach ($normalizers as $field => $attributes) {
            $value = $data[$field] ?? null;
            if (!is_string($value) || in_array($field, $primaryKey, true)) {
                continue;
            }

            if ($fields !== null) {
                if (!in_array($field, $fields, true)) {
                    continue;
                }
            } elseif (!$guardDisabled && !$entity->isPatchable($field)) {
                continue;
            }

            $context = compact('data', 'field', 'newRecord');
            foreach ($attributes as $attribute) {
                $value = $attribute->newInstance()->normalize($value, $context);
            }
            $normalized[$field] = $value;
        }

        return $normalized;
    }

    /**
     * Redeclaring a property replaces the inherited normalizers.
     *
     * @param class-string $class The concrete entity class.
     * @return array<string, list<\ReflectionAttribute<\Cake\ORM\Attribute\Marshal\NormalizerInterface>>>
     */
    private static function collectNormalizers(string $class): array
    {
        $normalizers = [];
        foreach (PropertyMetadataFactory::forClass($class) as $field => $declarations) {
            $property = $declarations[0];
            if ($property->isPrivate() && $property->class !== $class) {
                continue;
            }

            $attributes = $property->getAttributes(NormalizerInterface::class, ReflectionAttribute::IS_INSTANCEOF);
            if ($attributes !== []) {
                $normalizers[$field] = $attributes;
            }
        }

        return $normalizers;
    }

    /**
     * Returns the validation errors for a data set based on the passed options
     *
     * @param array $data The data to validate.
     * @param string|bool $validator Validator name or `true` for default validator.
     * @param bool $isNew Whether it is a new entity or one to be updated.
     * @param array<string, mixed> $context Additional validation context.
     * @return array The list of validation errors.
     * @throws \RuntimeException If no validator can be created.
     */
    protected function validate(array $data, string|bool $validator, bool $isNew, array $context = []): array
    {
        if (!$validator) {
            return [];
        }

        if ($validator === true) {
            $validator = null;
        }

        return $this->table->getValidator($validator)->validate($data, $isNew, $context);
    }

    /**
     * Returns data and options prepared to validate and marshall.
     *
     * @param array<string, mixed> $data The data to prepare.
     * @param array<string, mixed> $options The options passed to this marshaller.
     * @return array An array containing prepared data and options.
     */
    protected function prepareDataAndOptions(array $data, array $options): array
    {
        $options += ['validate' => true, 'fields' => null, 'strictFields' => false];

        $tableName = $this->table->getAlias();
        if (isset($data[$tableName]) && is_array($data[$tableName])) {
            $data += $data[$tableName];
            unset($data[$tableName]);
        }

        $data = new ArrayObject($data);
        $options = new ArrayObject($options);
        $this->table->dispatchEvent('Model.beforeMarshal', compact('data', 'options'));

        return [(array)$data, (array)$options];
    }

    /**
     * Create a new sub-marshaller and marshal the associated data.
     *
     * @param \Cake\ORM\Association $assoc The association to marshall
     * @param mixed $value The data to hydrate. If not an array, this method will return null.
     * @param array<string, mixed> $options List of options.
     * @return \Cake\Datasource\EntityInterface|array<\Cake\Datasource\EntityInterface>|null
     */
    protected function marshalAssociation(Association $assoc, mixed $value, array $options): EntityInterface|array|null
    {
        if (!is_array($value)) {
            return null;
        }
        $targetTable = $assoc->getTarget();
        $marshaller = $targetTable->marshaller();
        $types = [Association::ONE_TO_ONE, Association::MANY_TO_ONE];
        $type = $assoc->type();
        if (in_array($type, $types, true)) {
            return $marshaller->one($value, $options);
        }
        if ($type === Association::ONE_TO_MANY || $type === Association::MANY_TO_MANY) {
            $hasIds = array_key_exists('_ids', $value);
            $onlyIds = array_key_exists('onlyIds', $options) && $options['onlyIds'];

            if ($hasIds && is_array($value['_ids'])) {
                return $this->loadAssociatedByIds($assoc, $value['_ids']);
            }
            if ($hasIds || $onlyIds) {
                return [];
            }
        }
        if ($type === Association::MANY_TO_MANY) {
            assert($assoc instanceof BelongsToMany);

            return $marshaller->belongsToMany($assoc, $value, $options);
        }

        return $marshaller->many($value, $options);
    }

    /**
     * Hydrate many entities and their associated data.
     *
     * ### Options:
     *
     * - validate: Set to false to disable validation. Can also be a string of the validator ruleset to be applied.
     *   Defaults to true/default.
     * - associated: Associations listed here will be marshaled as well. Defaults to null.
     * - fields: An allowed list of fields to be assigned to the entity. If not present,
     *   the patchable fields list in the entity will be used. Defaults to null.
     * - patchableFields: A list of fields to allow or deny in entity patchable fields. Defaults to null
     * - guard: The `\Cake\Datasource\Enum\GuardMode` for mass assignment. Defaults to `GuardMode::Silent`.
     * - forceNew: When enabled, belongsToMany associations will have 'new' entities created
     *   when primary key values are set, and a record does not already exist. Normally primary key
     *   on missing entities would be ignored. Defaults to false.
     *
     * @param array $data The data to hydrate.
     * @param array<string, mixed> $options List of options
     * @return array<TEntity> An array of hydrated records.
     * @see \Cake\ORM\Table::newEntities()
     * @see \Cake\ORM\Entity::$patchable
     */
    public function many(array $data, array $options = []): array
    {
        $output = [];
        foreach ($data as $record) {
            if (!is_array($record)) {
                continue;
            }
            $output[] = $this->one($record, $options);
        }

        return $output;
    }

    /**
     * Marshals data for belongsToMany associations.
     *
     * Builds the related entities and handles the special casing
     * for junction table entities.
     *
     * @param \Cake\ORM\Association\BelongsToMany<\Cake\ORM\Table> $assoc The association to marshal.
     * @param array $data The data to convert into entities.
     * @param array<string, mixed> $options List of options.
     * @return array<\Cake\Datasource\EntityInterface> An array of built entities.
     * @throws \BadMethodCallException
     * @throws \InvalidArgumentException
     * @throws \RuntimeException
     */
    protected function belongsToMany(BelongsToMany $assoc, array $data, array $options = []): array
    {
        $associated = $options['associated'] ?? [];
        $forceNew = $options['forceNew'] ?? false;

        $data = array_values($data);

        $target = $assoc->getTarget();
        $primaryKey = array_flip((array)$target->getPrimaryKey());
        $records = [];
        $conditions = [];
        $primaryCount = count($primaryKey);
        $junctionProperty = $assoc->getJunctionProperty();
        $options += ['junctionProperty' => $junctionProperty];

        foreach ($data as $i => $row) {
            if (!is_array($row)) {
                continue;
            }
            if (array_intersect_key($primaryKey, $row) === $primaryKey) {
                $keys = array_intersect_key($row, $primaryKey);
                if (count($keys) === $primaryCount) {
                    $rowConditions = [];
                    foreach ($keys as $key => $value) {
                        $rowConditions[$target->aliasField($key)] = $value;
                    }

                    if ($forceNew && !$target->exists($rowConditions)) {
                        $records[$i] = $this->one($row, $options);
                    }

                    $conditions[] = $rowConditions;
                }
            } else {
                $records[$i] = $this->one($row, $options);
            }
        }

        if ($conditions !== []) {
            /** @var \Traversable<\Cake\Datasource\EntityInterface> $results */
            $results = $target->find()
                ->andWhere(fn(QueryExpression $exp): QueryExpression => $exp->or($conditions))
                ->all();

            $keyFields = array_keys($primaryKey);

            $existing = [];
            foreach ($results as $row) {
                $k = implode(';', $row->extract($keyFields));
                $existing[$k] = $row;
            }

            foreach ($data as $i => $row) {
                $key = [];
                foreach ($keyFields as $k) {
                    if (isset($row[$k])) {
                        $key[] = $row[$k];
                    }
                }
                $key = implode(';', $key);

                // Update existing record and child associations
                if (isset($existing[$key])) {
                    $records[$i] = $this->merge($existing[$key], $row, $options);
                }
            }
        }

        $jointMarshaller = $assoc->junction()->marshaller();

        $nested = [];
        if (isset($associated[$junctionProperty])) {
            $nested = (array)$associated[$junctionProperty];
        }

        foreach ($records as $i => $record) {
            // Update junction table data in the junction property (_joinData).
            if (isset($data[$i][$junctionProperty])) {
                $joinData = $jointMarshaller->one($data[$i][$junctionProperty], $nested);
                $record->set($junctionProperty, $joinData);
            }
        }

        return $records;
    }

    /**
     * Loads a list of belongs to many from ids.
     *
     * @param \Cake\ORM\Association $assoc The association class for the belongsToMany association.
     * @param array $ids The list of ids to load.
     * @return array<\Cake\Datasource\EntityInterface> An array of entities.
     */
    protected function loadAssociatedByIds(Association $assoc, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $target = $assoc->getTarget();
        $primaryKey = (array)$target->getPrimaryKey();
        $multi = count($primaryKey) > 1;
        $primaryKey = array_map($target->aliasField(...), $primaryKey);

        if ($multi) {
            $first = current($ids);
            if (!is_array($first) || count($first) !== count($primaryKey)) {
                return [];
            }
            $type = [];
            $schema = $target->getSchema();
            foreach ((array)$target->getPrimaryKey() as $column) {
                $type[] = $schema->getColumnType($column);
            }
            $filter = new TupleComparison($primaryKey, $ids, $type, 'IN');
        } else {
            $filter = [$primaryKey[0] => in($ids)];
        }

        /** @var \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query */
        $query = $target->find()->where($filter);

        return $query->toArray();
    }

    /**
     * Merges `$data` into `$entity` and recursively does the same for each one of
     * the association names passed in `$options`. When merging associations, if an
     * entity is not present in the parent entity for a given association, a new one
     * will be created.
     *
     * When merging HasMany or BelongsToMany associations, all the entities in the
     * `$data` array will appear, those that can be matched by primary key will get
     * the data merged, but those that cannot, will be discarded. `ids` option can be used
     * to determine whether the association must use the `_ids` format.
     *
     * ### Options:
     *
     * - associated: Associations listed here will be marshaled as well.
     * - validate: Whether to validate data before hydrating the entities. Can
     *   also be set to a string to use a specific validator. Defaults to true/default.
     * - fields: An allowed list of fields to be assigned to the entity. If not present
     *   the patchable fields list in the entity will be used.
     * - patchableFields: A list of fields to allow or deny in entity patchable fields.
     * - guard: The `\Cake\Datasource\Enum\GuardMode` for mass assignment. Defaults to `GuardMode::Silent`.
     *
     * The above options can be used in each nested `associated` array. In addition to the above
     * options you can also use the `onlyIds` option for HasMany and BelongsToMany associations.
     * When true this option restricts the request data to only be read from `_ids`.
     *
     * ```
     * $result = $marshaller->merge($entity, $data, [
     *   'associated' => ['Tags' => ['onlyIds' => true]]
     * ]);
     * ```
     *
     * ```
     * $result = $marshaller->merge($entity, $data, [
     *   'associated' => [
     *     'Tags' => ['DeeperAssoc1', 'DeeperAssoc2']
     *   ]
     * ]);
     * ```
     *
     * @template TMergedEntity of \Cake\Datasource\EntityInterface
     * @param TMergedEntity $entity the entity that will get the
     * data merged in
     * @param array $data key value list of fields to be merged into the entity
     * @param array<string, mixed> $options List of options.
     * @return TMergedEntity
     * @see \Cake\ORM\Entity::$patchable
     */
    public function merge(EntityInterface $entity, array $data, array $options = []): EntityInterface
    {
        [$data, $options] = $this->prepareDataAndOptions($data, $options);
        $guard = GuardMode::fromOptions($options);

        $isNew = $entity->isNew();
        $keys = [];

        if (!$isNew) {
            $keys = $entity->extract((array)$this->table->getPrimaryKey());
        }

        $strict = !isset($options['fields']) && $guard === GuardMode::Strict;
        $patchableFields = (array)($options['patchableFields'] ?? []);
        $restore = $strict && $patchableFields !== [] ? $entity->capturePatchability() : null;

        try {
            foreach ($patchableFields as $key => $value) {
                $entity->setPatchable($key, $value);
            }

            $normalized = $this->normalizeFields($entity, $data, $options);
            $fieldsToValidate = $options['strictFields'] ? (array)$options['fields'] : [];
            $context = [
                'entity' => $entity,
                'fields' => $fieldsToValidate,
            ];
            $errors = $this->validate($normalized + $keys, $options['validate'], $isNew, $context);

            // Plain column conversions leave the entity untouched until patch() checks the fields.
            // Check earlier when recording invalid values or running association or custom mappers.
            if (
                $strict && (
                    $errors !== []
                    || ($options['associated'] ?? []) !== []
                    || count($this->table->behaviors()) > 0
                    || static::class !== self::class
                )
            ) {
                $values = $errors === [] ? $data : array_diff_key($data, array_filter($errors));
                GuardMode::assertPatchableFields($entity, $values);
            }

            $options['isMerge'] = true;
            $propertyMap = $this->buildPropertyMap($normalized, $options);
            $properties = [];
            /**
             * @var string $key
             */
            foreach ($normalized as $key => $value) {
                if (!empty($errors[$key])) {
                    if ($entity instanceof InvalidPropertyInterface) {
                        $entity->setInvalidField($key, $data[$key]);
                    }
                    continue;
                }

                if (isset($propertyMap[$key])) {
                    if (
                        is_array($value)
                        && !isset($options['fields'])
                        && $guard === GuardMode::Silent
                        && !$entity->isPatchable((string)$key)
                    ) {
                        continue;
                    }
                    $value = $propertyMap[$key]($value, $entity);
                }
                $properties[$key] = $value;
            }

            $entity->setErrors($errors);
            if (!isset($options['fields'])) {
                $entity->patch($properties, ['guard' => $guard]);
            }
        } catch (Throwable $exception) {
            if ($restore !== null) {
                $restore();
            }
            throw $exception;
        }

        if (!isset($options['fields'])) {
            foreach ($properties as $field => $value) {
                if ($value instanceof EntityInterface) {
                    $entity->setDirty($field, $value->isDirty());
                }
            }
            $this->dispatchAfterMarshal($entity, $data, $options);

            return $entity;
        }

        foreach ((array)$options['fields'] as $field) {
            assert(is_string($field));
            if (!array_key_exists($field, $properties)) {
                continue;
            }
            $entity->set($field, $properties[$field]);
            if ($properties[$field] instanceof EntityInterface) {
                $entity->setDirty($field, $properties[$field]->isDirty());
            }
        }
        $this->dispatchAfterMarshal($entity, $data, $options);

        return $entity;
    }

    /**
     * Merges each of the elements from `$data` into each of the entities in `$entities`
     * and recursively does the same for each of the association names passed in
     * `$options`. When merging associations, if an entity is not present in the parent
     * entity for a given association, a new one will be created.
     *
     * Records in `$data` are matched against the entities using the primary key
     * column. Entries in `$entities` that cannot be matched to any record in
     * `$data` will be discarded. Records in `$data` that could not be matched will
     * be marshaled as a new entity.
     *
     * When merging HasMany or BelongsToMany associations, all the entities in the
     * `$data` array will appear, those that can be matched by primary key will get
     * the data merged, but those that cannot, will be discarded.
     *
     * ### Options:
     *
     * - validate: Whether to validate data before hydrating the entities. Can
     *   also be set to a string to use a specific validator. Defaults to true/default.
     * - associated: Associations listed here will be marshaled as well.
     * - fields: An allowed list of fields to be assigned to the entity. If not present,
     *   the patchable fields list in the entity will be used.
     * - patchableFields: A list of fields to allow or deny in entity patchable fields.
     * - guard: The `\Cake\Datasource\Enum\GuardMode` for mass assignment. Defaults to `GuardMode::Silent`.
     *
     * @template TMergedEntity of \Cake\Datasource\EntityInterface
     * @param iterable<TMergedEntity> $entities the entities that will get the
     *   data merged in
     * @param array $data list of arrays to be merged into the entities
     * @param array<string, mixed> $options List of options.
     * @return array<TEntity|TMergedEntity>
     * @see \Cake\ORM\Entity::$patchable
     */
    public function mergeMany(iterable $entities, array $data, array $options = []): array
    {
        $primary = (array)$this->table->getPrimaryKey();

        $indexed = [];
        $new = [];
        // An empty string can be a part of a composite key, so an entity can still have one of these keys.
        $emptyKeys = [];
        $missingKeys = [];
        foreach ($data as $i => $element) {
            $keys = [];
            $isMissing = false;
            foreach ($primary as $column) {
                $keys[] = (string)($element[$column] ?? '');
                $isMissing = $isMissing || !isset($element[$column]);
            }
            $key = implode(';', $keys);
            if (!in_array('', $keys, true)) {
                $indexed[$key] ??= $element;
                continue;
            }
            $new[$i] = $element;
            if (count($primary) > 1) {
                if ($isMissing) {
                    $missingKeys[$key] ??= $i;
                } else {
                    $emptyKeys[$key] ??= $i;
                }
            }
        }
        $output = [];

        foreach ($entities as $entity) {
            if (!($entity instanceof EntityInterface)) {
                continue;
            }

            $keys = $entity->extract($primary);
            $key = implode(';', $keys);
            if (isset($indexed[$key])) {
                $output[] = $this->merge($entity, $indexed[$key], $options);
                unset($indexed[$key]);
                continue;
            }

            // A record without all key columns is new, it only belongs to an entity which doesn't have them either.
            $i = $emptyKeys[$key] ?? null;
            if (in_array(null, $keys, true)) {
                $i = $missingKeys[$key] ?? $i;
            }
            if ($i !== null && isset($new[$i])) {
                $output[] = $this->merge($entity, $new[$i], $options);
                unset($new[$i]);
            }
        }

        $conditions = new Collection($indexed)
            ->map(fn($data, $key): array => explode(';', (string)$key))
            ->filter(fn($keys): bool => count(Hash::filter($keys)) === count($primary))
            ->reduce(function ($conditions, $keys) use ($primary) {
                $fields = array_map($this->table->aliasField(...), $primary);
                $conditions['OR'][] = array_combine($fields, $keys);

                return $conditions;
            }, ['OR' => []]);
        $maybeExistentQuery = $this->table->find()->where($conditions);

        if ($indexed && count($maybeExistentQuery->clause('where'))) {
            /**
             * phpcs:ignore SlevomatCodingStandard.Namespaces.FullyQualifiedClassNameInAnnotation.NonFullyQualifiedClassName
             * @var \Traversable<TEntity> $existent
             */
            $existent = $maybeExistentQuery->all();
            foreach ($existent as $entity) {
                $key = implode(';', $entity->extract($primary));
                if (isset($indexed[$key])) {
                    $output[] = $this->merge($entity, $indexed[$key], $options);
                    unset($indexed[$key]);
                }
            }
        }

        foreach (new Collection($indexed)->append($new) as $value) {
            if (!is_array($value)) {
                continue;
            }
            /**
             * phpcs:ignore SlevomatCodingStandard.Namespaces.FullyQualifiedClassNameInAnnotation.NonFullyQualifiedClassName
             * @var TEntity $entity
             */
            $entity = $this->one($value, $options);
            $output[] = $entity;
        }

        return $output;
    }

    /**
     * Creates a new sub-marshaller and merges the associated data.
     *
     * @param \Cake\Datasource\EntityInterface|non-empty-array<\Cake\Datasource\EntityInterface>|null $original The original entity
     * @param \Cake\ORM\Association $assoc The association to merge
     * @param mixed $value The array of data to hydrate. If not an array, this method will return null.
     * @param array<string, mixed> $options List of options.
     * @return \Cake\Datasource\EntityInterface|array<\Cake\Datasource\EntityInterface>|null
     */
    protected function mergeAssociation(
        EntityInterface|array|null $original,
        Association $assoc,
        mixed $value,
        array $options,
    ): EntityInterface|array|null {
        if (!$original) {
            return $this->marshalAssociation($assoc, $value, $options);
        }
        if (!is_array($value)) {
            return null;
        }

        $targetTable = $assoc->getTarget();
        $marshaller = $targetTable->marshaller();
        $types = [Association::ONE_TO_ONE, Association::MANY_TO_ONE];
        $type = $assoc->type();
        if (in_array($type, $types, true)) {
            /** @var \Cake\Datasource\EntityInterface $original */
            return $marshaller->merge($original, $value, $options);
        }
        if ($type === Association::MANY_TO_MANY && is_array($original)) {
            assert($assoc instanceof BelongsToMany);

            return $marshaller->mergeBelongsToMany($original, $assoc, $value, $options);
        }

        if ($type === Association::ONE_TO_MANY) {
            $hasIds = array_key_exists('_ids', $value);
            $onlyIds = array_key_exists('onlyIds', $options) && $options['onlyIds'];
            if ($hasIds && is_array($value['_ids'])) {
                return $this->loadAssociatedByIds($assoc, $value['_ids']);
            }
            if ($hasIds || $onlyIds) {
                return [];
            }
        }

        /**
         * @var non-empty-array<\Cake\Datasource\EntityInterface> $original
         */
        return $marshaller->mergeMany($original, $value, $options);
    }

    /**
     * Creates a new sub-marshaller and merges the associated data for a BelongstoMany
     * association.
     *
     * @param array<\Cake\Datasource\EntityInterface> $original The original entities list.
     * @param \Cake\ORM\Association\BelongsToMany<\Cake\ORM\Table> $assoc The association to marshall
     * @param array $value The data to hydrate
     * @param array<string, mixed> $options List of options.
     * @return array<\Cake\Datasource\EntityInterface>
     */
    protected function mergeBelongsToMany(array $original, BelongsToMany $assoc, array $value, array $options): array
    {
        $associated = $options['associated'] ?? [];

        $hasIds = array_key_exists('_ids', $value);
        $onlyIds = array_key_exists('onlyIds', $options) && $options['onlyIds'];

        if ($hasIds && is_array($value['_ids'])) {
            return $this->loadAssociatedByIds($assoc, $value['_ids']);
        }
        if ($hasIds || $onlyIds) {
            return [];
        }

        $junctionProperty = $assoc->getJunctionProperty();
        if ($associated && !in_array($junctionProperty, $associated, true) && !isset($associated[$junctionProperty])) {
            return $this->mergeMany($original, $value, $options);
        }

        return $this->mergeJoinData($original, $assoc, $value, $options);
    }

    /**
     * Merge the special junction property (_joinData) into the entity set.
     *
     * @param array<\Cake\Datasource\EntityInterface> $original The original entities list.
     * @param \Cake\ORM\Association\BelongsToMany<\Cake\ORM\Table> $assoc The association to marshall
     * @param array $value The data to hydrate
     * @param array<string, mixed> $options List of options.
     * @return array<\Cake\Datasource\EntityInterface> An array of entities
     */
    protected function mergeJoinData(array $original, BelongsToMany $assoc, array $value, array $options): array
    {
        $associated = $options['associated'] ?? [];
        $extra = [];
        $junctionProperty = $assoc->getJunctionProperty();
        foreach ($original as $entity) {
            // Mark joinData as patchable so we can marshal it properly.
            $entity->setPatchable($junctionProperty, true);

            $joinData = $this->fieldValue($entity, $junctionProperty);
            if ($joinData instanceof EntityInterface) {
                $extra[spl_object_id($entity)] = $joinData;
            }
        }

        $joint = $assoc->junction();
        $marshaller = $joint->marshaller();

        $nested = [];
        if (isset($associated[$junctionProperty])) {
            $nested = (array)$associated[$junctionProperty];
        }

        $options['patchableFields'] ??= [$junctionProperty => true];

        $records = $this->mergeMany($original, $value, $options);
        foreach ($records as $record) {
            $hash = spl_object_id($record);
            $value = $this->fieldValue($record, $junctionProperty);

            // Already an entity, no further marshaling required.
            if ($value instanceof EntityInterface) {
                continue;
            }

            // Scalar data can't be handled
            if (!is_array($value)) {
                $record->unset($junctionProperty);
                continue;
            }

            // Marshal data into the old object, or make a new joinData object.
            if (isset($extra[$hash])) {
                $record->set($junctionProperty, $marshaller->merge($extra[$hash], $value, $nested));
            } else {
                $joinData = $marshaller->one($value, $nested);
                $record->set($junctionProperty, $joinData);
            }
        }

        return $records;
    }

    /**
     * dispatch Model.afterMarshal event.
     *
     * @param \Cake\Datasource\EntityInterface $entity The entity that was marshaled.
     * @param array $data readOnly $data to use.
     * @param array<string, mixed> $options List of options that are readOnly.
     */
    protected function dispatchAfterMarshal(EntityInterface $entity, array $data, array $options = []): void
    {
        $data = new ArrayObject($data);
        $options = new ArrayObject($options);
        $this->table->dispatchEvent('Model.afterMarshal', compact('entity', 'data', 'options'));
    }

    /**
     * Get the value of a field from an entity.
     *
     * It checks whether the field exists in the entity before getting the value
     * to avoid MissingPropertyException if `requireFieldPresence` is enabled.
     *
     * @param \Cake\Datasource\EntityInterface $entity The entity to extract the field from.
     * @param string $field The field to extract.
     */
    protected function fieldValue(EntityInterface $entity, string $field): mixed
    {
        return $entity->has($field) ? $entity->get($field) : null;
    }
}
