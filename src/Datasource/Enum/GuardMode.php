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
namespace Cake\Datasource\Enum;

use Cake\Datasource\EntityInterface;
use Cake\Datasource\Exception\GuardedFieldException;
use InvalidArgumentException;

/**
 * Controls how mass assignment handles fields that are not patchable.
 */
enum GuardMode
{
    /**
     * Assign all fields, ignoring patchability rules.
     */
    case Disabled;

    /**
     * Skip guarded fields.
     */
    case Silent;

    /**
     * Reject the entire patch if it contains guarded fields.
     */
    case Strict;

    /**
     * Resolve the guard before entity or association assignment begins.
     *
     * @internal
     * @param array<string, mixed> $options Assignment options.
     * @throws \InvalidArgumentException If the guard mode is invalid.
     */
    public static function fromOptions(array $options): self
    {
        if (!array_key_exists('guard', $options)) {
            return self::Silent;
        }

        $guard = $options['guard'];
        if (!$guard instanceof self) {
            throw new InvalidArgumentException(
                'Invalid `guard` option. Use GuardMode::Silent for true or GuardMode::Disabled for false.',
            );
        }

        return $guard;
    }

    /**
     * Check all fields before modifying the entity or its original fields.
     *
     * @internal
     * @param \Cake\Datasource\EntityInterface $entity Entity receiving the patch.
     * @param list<string|int> $fields Field names to check.
     * @param array<string, bool> $overrides Pending overrides for this patch.
     * @throws \Cake\Datasource\Exception\GuardedFieldException
     * @throws \InvalidArgumentException
     */
    public static function assertPatchableFields(EntityInterface $entity, array $fields, array $overrides = []): void
    {
        $guarded = [];
        foreach ($fields as $field) {
            $field = (string)$field;
            if ($field === '') {
                throw new InvalidArgumentException('Cannot set an empty field');
            }
            $patchable = $overrides[$field] ?? $overrides['*'] ?? $entity->isPatchable($field);
            if (!$patchable) {
                $guarded[] = $field;
            }
        }

        if ($guarded !== []) {
            throw new GuardedFieldException([
                'fields' => implode('`, `', $guarded),
                'entity' => $entity::class,
            ]);
        }
    }
}
