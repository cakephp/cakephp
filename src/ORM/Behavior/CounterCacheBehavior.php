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
namespace Cake\ORM\Behavior;

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Association;
use Cake\ORM\Association\BelongsTo;
use Cake\ORM\Behavior;
use Cake\ORM\Query\SelectQuery;
use Closure;
use WeakMap;

/**
 * CounterCache behavior
 *
 * Enables models to cache the amount of connections in a given relation.
 *
 * Examples with Post model belonging to User model
 *
 * Regular counter cache
 * ```
 * [
 *     'Users' => [
 *         'post_count'
 *     ]
 * ]
 * ```
 *
 * Counter cache with scope
 * ```
 * [
 *     'Users' => [
 *         'posts_published' => [
 *             'conditions' => [
 *                 'published' => true
 *             ]
 *         ]
 *     ]
 * ]
 * ```
 *
 * Counter cache using custom find
 * ```
 * [
 *     'Users' => [
 *         'posts_published' => [
 *             'finder' => 'published' // Will be using findPublished()
 *         ]
 *     ]
 * ]
 * ```
 *
 * Counter cache using lambda function returning the count
 * This is equivalent to example #2
 *
 * ```
 * [
 *     'Users' => [
 *         'posts_published' => function (EventInterface $event, EntityInterface $entity, Table $table) {
 *             $query = $table->find('all')->where([
 *                 'published' => true,
 *                 'user_id' => $entity->get('user_id')
 *             ]);
 *             return $query->count();
 *          }
 *     ]
 * ]
 * ```
 *
 * When using a lambda function you can return `false` to disable updating the counter value
 * for the current operation.
 *
 * Ignore updating the field if it is dirty
 * ```
 * [
 *     'Users' => [
 *         'posts_published' => [
 *             'ignoreDirty' => true
 *         ]
 *     ]
 * ]
 * ```
 *
 * You can disable counter updates entirely by sending the `ignoreCounterCache` option
 * to your save operation:
 *
 * ```
 * $this->Articles->save($article, ['ignoreCounterCache' => true]);
 * ```
 */
class CounterCacheBehavior extends Behavior
{
    /**
     * Store the fields which should be ignored
     *
     * @var array<string, array<string, bool>>
     */
    protected array $_ignoreDirty = [];

    /**
     * Foreign key columns as they were before a save, if the entity doesn't know the original values.
     *
     * @var \WeakMap<\Cake\Datasource\EntityInterface, array<string, mixed>>|null
     */
    private ?WeakMap $storedKeys = null;

    /**
     * beforeSave callback.
     *
     * Check if a field, which should be ignored, is dirty. Reads the foreign keys that are
     * about to be overwritten, if the entity has no original value for them.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event The beforeSave event that was fired
     * @param \Cake\Datasource\EntityInterface $entity The entity that is going to be saved
     * @param \ArrayObject<string, mixed> $options The options for the query
     */
    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if (isset($options['ignoreCounterCache']) && $options['ignoreCounterCache'] === true) {
            return;
        }

        foreach ($this->_config as $assoc => $settings) {
            $assoc = $this->_table->getAssociation($assoc);
            /** @var string|int $field */
            foreach ($settings as $field => $config) {
                if (is_int($field)) {
                    continue;
                }

                $registryAlias = $assoc->getTarget()->getRegistryAlias();
                $entityAlias = $assoc->getProperty();
                $assocEntity = $entity->$entityAlias;

                if (
                    !is_callable($config) &&
                    isset($config['ignoreDirty']) &&
                    $config['ignoreDirty'] === true &&
                    $assocEntity instanceof EntityInterface &&
                    $assocEntity->isDirty($field)
                ) {
                    $this->_ignoreDirty[$registryAlias][$field] = true;
                }
            }
        }

        $this->readStoredKeys($entity);
    }

    /**
     * afterSave callback.
     *
     * Makes sure to update counter cache when a new record is created or updated.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event The afterSave event that was fired.
     * @param \Cake\Datasource\EntityInterface $entity The entity that was saved.
     * @param \ArrayObject<string, mixed> $options The options for the query
     */
    public function afterSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if (isset($options['ignoreCounterCache']) && $options['ignoreCounterCache'] === true) {
            return;
        }

        $this->_processAssociations($event, $this->withStoredKeys($entity));
        $this->_ignoreDirty = [];
    }

    /**
     * beforeDelete callback.
     *
     * Loads the foreign keys that were not selected, they can't be read in afterDelete() anymore.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event The beforeDelete event that was fired.
     * @param \Cake\Datasource\EntityInterface $entity The entity that is going to be deleted.
     * @param \ArrayObject<string, mixed> $options The options for the query
     */
    public function beforeDelete(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if (isset($options['ignoreCounterCache']) && $options['ignoreCounterCache'] === true) {
            return;
        }

        $missing = [];
        foreach (array_keys($this->_config) as $assoc) {
            /** @var array<string> $foreignKeys */
            $foreignKeys = (array)$this->_table->getAssociation($assoc)->getForeignKey();
            $missing = array_merge($missing, $this->missingColumns($entity, $foreignKeys));
        }
        if ($missing !== []) {
            $this->loadColumns($entity, array_unique($missing));
        }
    }

    /**
     * afterDelete callback.
     *
     * Makes sure to update counter cache when a record is deleted.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event The afterDelete event that was fired.
     * @param \Cake\Datasource\EntityInterface $entity The entity that was deleted.
     * @param \ArrayObject<string, mixed> $options The options for the query
     */
    public function afterDelete(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        if (isset($options['ignoreCounterCache']) && $options['ignoreCounterCache'] === true) {
            return;
        }

        $this->_processAssociations($event, $entity);
    }

    /**
     * Update counter cache for a batch of records.
     *
     * Counter caches configured to use closures will not be updated by the method.
     *
     * @param string|null $assocName The association name to update counter cache for.
     *  If null, all configured associations will be processed.
     * @param int $limit The number of records to update per page/iteration.
     * @param int|null $page The page/iteration number. If null (default), all
     *   records will be updated one page at a time.
     * @since 5.2.0
     */
    public function updateCounterCache(?string $assocName = null, int $limit = 100, ?int $page = null): void
    {
        $config = $this->_config;
        if ($assocName !== null) {
            $config = [$assocName => $config[$assocName]];
        }

        foreach ($config as $assoc => $settings) {
            /** @var \Cake\ORM\Association\BelongsTo<\Cake\ORM\Table> $belongsTo */
            $belongsTo = $this->_table->getAssociation($assoc);

            foreach ($settings as $field => $config) {
                if ($config instanceof Closure) {
                    // Skip counter cache fields that use a closure
                    continue;
                }

                if (is_int($field)) {
                    $field = $config;
                    $config = [];
                }

                $this->updateCountForAssociation($belongsTo, $field, $config, $limit, $page);
            }
        }
    }

    /**
     * Update counter cache for the given association.
     *
     * @param \Cake\ORM\Association\BelongsTo<\Cake\ORM\Table> $assoc The association object.
     * @param string $field Counter cache field.
     * @param array $config Config array.
     * @param int $limit Limit.
     * @param int|null $page Page number.
     */
    protected function updateCountForAssociation(
        BelongsTo $assoc,
        string $field,
        array $config,
        int $limit = 100,
        ?int $page = null,
    ): void {
        $primaryKeys = (array)$assoc->getBindingKey();
        /** @var array<string> $foreignKeys */
        $foreignKeys = (array)$assoc->getForeignKey();

        $query = $assoc->getTarget()->find()
            ->select($primaryKeys)
            ->limit($limit);

        foreach ($primaryKeys as $key) {
            $query->orderByAsc($key);
        }

        $singlePage = $page !== null;
        $page ??= 1;

        do {
            $results = $query
                ->page($page++)
                ->all();

            /** @var \Cake\Datasource\EntityInterface $entity */
            foreach ($results as $entity) {
                $keys = $entity->extract($primaryKeys);
                $updateConditions = $this->keyConditions($primaryKeys, $keys);
                if (!$this->_shouldUpdateCount($updateConditions)) {
                    continue;
                }

                $countConditions = $this->keyConditions($foreignKeys, $keys);
                $count = $this->_getCount($config, $countConditions);
                $assoc->getTarget()->updateAll([$field => $count], $updateConditions);
            }
        } while (!$singlePage && $results->count() === $limit);
    }

    /**
     * Iterate all associations and update counter caches.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event instance.
     * @param \Cake\Datasource\EntityInterface $entity Entity.
     */
    protected function _processAssociations(EventInterface $event, EntityInterface $entity): void
    {
        foreach ($this->_config as $assoc => $settings) {
            $assoc = $this->_table->getAssociation($assoc);
            $this->_processAssociation($event, $entity, $assoc, $settings);
        }
    }

    /**
     * Updates counter cache for a single association
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event instance.
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param \Cake\ORM\Association $assoc The association object
     * @param array $settings The settings for counter cache for this association
     * @throws \RuntimeException If invalid callable is passed.
     */
    protected function _processAssociation(
        EventInterface $event,
        EntityInterface $entity,
        Association $assoc,
        array $settings,
    ): void {
        /** @var array<string> $foreignKeys */
        $foreignKeys = (array)$assoc->getForeignKey();
        $primaryKeys = (array)$assoc->getBindingKey();

        $missing = $this->missingColumns($entity, $foreignKeys);
        // The foreign key of an existing record can't have changed if none of its columns is set.
        if ($missing !== [] && ($entity->isNew() || count($missing) < count($foreignKeys))) {
            // Use a copy to leave the saved entity as it is.
            $entity = clone $entity;
            $this->loadColumns($entity, $missing);
        }

        $keys = $entity->extract($foreignKeys);
        $countConditions = $this->keyConditions($foreignKeys, $keys);
        $updateConditions = $this->keyConditions($primaryKeys, $keys);

        $countOriginalConditions = [];
        $updateOriginalConditions = null;
        $changedKeys = $entity->extractOriginalChanged($foreignKeys);
        if ($changedKeys !== []) {
            // Composite keys need the unchanged columns as well.
            $originalKeys = array_replace($keys, $changedKeys);
            $countOriginalConditions = $this->keyConditions($foreignKeys, $originalKeys);
            $updateOriginalConditions = $this->keyConditions($primaryKeys, $originalKeys);
        }

        foreach ($settings as $field => $config) {
            if (is_int($field)) {
                $field = $config;
                $config = [];
            }

            if (
                isset($this->_ignoreDirty[$assoc->getTarget()->getRegistryAlias()][$field]) &&
                $this->_ignoreDirty[$assoc->getTarget()->getRegistryAlias()][$field]
            ) {
                continue;
            }

            if ($this->_shouldUpdateCount($updateConditions)) {
                if ($config instanceof Closure) {
                    $count = $config($event, $entity, $this->_table, false);
                } else {
                    $count = $this->_getCount($config, $countConditions);
                }
                if ($count !== false) {
                    $assoc->getTarget()->updateAll([$field => $count], $updateConditions);
                }
            }

            if ($updateOriginalConditions && $this->_shouldUpdateCount($updateOriginalConditions)) {
                if ($config instanceof Closure) {
                    $count = $config($event, $entity, $this->_table, true);
                } else {
                    $count = $this->_getCount($config, $countOriginalConditions);
                }
                if ($count !== false) {
                    $assoc->getTarget()->updateAll([$field => $count], $updateOriginalConditions);
                }
            }
        }
    }

    /**
     * Remembers the stored foreign key of an existing record when it is going to change
     * and the entity has no original values, because the columns were not selected.
     *
     * @param \Cake\Datasource\EntityInterface $entity The entity that is going to be saved.
     */
    private function readStoredKeys(EntityInterface $entity): void
    {
        $this->storedKeys ??= new WeakMap();
        unset($this->storedKeys[$entity]);
        if ($entity->isNew() || !$entity->has((array)$this->_table->getPrimaryKey())) {
            return;
        }

        // Saving a changed associated record sets its foreign key as well.
        $parentKeys = [];
        foreach ($this->_table->associations()->getByType('BelongsTo') as $parent) {
            if ($entity->isDirty($parent->getProperty())) {
                $parentKeys = array_merge($parentKeys, (array)$parent->getForeignKey());
            }
        }

        $columns = [];
        foreach (array_keys($this->_config) as $assoc) {
            /** @var array<string> $foreignKeys */
            $foreignKeys = (array)$this->_table->getAssociation($assoc)->getForeignKey();
            $missing = $this->missingColumns($entity, $foreignKeys);
            if ($missing === $foreignKeys && array_intersect($foreignKeys, $parentKeys) === []) {
                continue;
            }

            $changed = array_filter(
                $foreignKeys,
                fn(string $column): bool => $entity->isDirty($column) && !$entity->hasOriginal($column),
            );
            $columns = array_merge($columns, $missing, $changed);
        }
        if ($columns !== []) {
            $this->storedKeys[$entity] = $this->storedColumns($entity, array_unique($columns));
        }
    }

    /**
     * Returns a copy of the entity that has the stored foreign keys as original values.
     *
     * @param \Cake\Datasource\EntityInterface $entity The entity that was saved.
     */
    private function withStoredKeys(EntityInterface $entity): EntityInterface
    {
        $storedKeys = $this->storedKeys[$entity] ?? [];
        unset($this->storedKeys[$entity]);
        if ($storedKeys === []) {
            return $entity;
        }

        $entity = clone $entity;
        foreach ($storedKeys as $column => $original) {
            $value = $entity->has($column) ? $entity->get($column) : $original;
            $entity->set($column, $original, ['setter' => false]);
            $entity->setDirty($column, false);
            $entity->set($column, $value, ['setter' => false]);
        }

        return $entity;
    }

    /**
     * Returns the columns that the entity doesn't have, because they were not
     * selected from the database.
     *
     * @param \Cake\Datasource\EntityInterface $entity The entity to check.
     * @param array<string> $columns The columns to look for.
     * @return array<string>
     */
    private function missingColumns(EntityInterface $entity, array $columns): array
    {
        return array_filter($columns, fn(string $column): bool => !$entity->has($column));
    }

    /**
     * Sets columns of the entity to the values of the saved record.
     *
     * @param \Cake\Datasource\EntityInterface $entity The entity to change.
     * @param array<string> $columns The columns to read.
     */
    private function loadColumns(EntityInterface $entity, array $columns): void
    {
        foreach ($this->storedColumns($entity, $columns) as $column => $value) {
            $entity->set($column, $value, ['setter' => false]);
            $entity->setDirty($column, false);
        }
    }

    /**
     * Reads columns of the saved record.
     *
     * @param \Cake\Datasource\EntityInterface $entity The entity of the record.
     * @param array<string> $columns The columns to read.
     * @return array<string, mixed>
     */
    private function storedColumns(EntityInterface $entity, array $columns): array
    {
        return (array)$this->_table->selectQuery()
            ->select($columns)
            ->where($entity->extract((array)$this->_table->getPrimaryKey()))
            ->disableHydration()
            ->first();
    }

    /**
     * Builds the conditions for a key from the values of the key on the other side of the association.
     *
     * @param array<string> $columns The columns of the key.
     * @param array $values The values in the order of the columns.
     * @return array<string, mixed>
     */
    private function keyConditions(array $columns, array $values): array
    {
        $conditions = [];
        foreach (array_combine($columns, $values) as $column => $value) {
            $conditions[$value === null ? $column . ' IS' : $column] = $value;
        }

        return $conditions;
    }

    /**
     * Checks if the count should be updated given a set of conditions.
     *
     * @param array $conditions Conditions to update count.
     * @return bool True if the count update should happen, false otherwise.
     */
    protected function _shouldUpdateCount(array $conditions): bool
    {
        return !empty(array_filter($conditions, function ($value): bool {
            return $value !== null;
        }));
    }

    /**
     * Fetches and returns the count for a single field in an association
     *
     * @param array<string, mixed> $config The counter cache configuration for a single field
     * @param array $conditions Additional conditions given to the query
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface|array>|int The query to fetch the number of
     *   relations matching the given config and conditions or the number itself.
     */
    protected function _getCount(array $config, array $conditions): SelectQuery|int
    {
        $finder = 'all';
        if (!empty($config['finder'])) {
            $finder = $config['finder'];
            unset($config['finder']);
        }

        $config['conditions'] = array_merge($conditions, $config['conditions'] ?? []);
        $query = $this->_table->find($finder, ...$config);

        if (isset($config['useSubQuery']) && $config['useSubQuery'] === false) {
            return $query->count();
        }

        return $query
            ->select(['count' => $query->func()->count('*')], true)
            ->orderBy([], true);
    }
}
