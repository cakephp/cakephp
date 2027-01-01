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
namespace Cake\Database\Enum;

use InvalidArgumentException;

/**
 * Standard SQL join types for queries and associations.
 */
enum JoinType: string
{
    case INNER = 'INNER';
    case LEFT = 'LEFT';
    case RIGHT = 'RIGHT';
    case FULL = 'FULL';

    /**
     * Accept case-insensitive join names and the optional OUTER keyword.
     *
     * @throws \InvalidArgumentException If the join type is unknown.
     */
    public static function resolve(self|string $type): self
    {
        if ($type instanceof self) {
            return $type;
        }

        return self::tryResolve($type)
            ?? throw new InvalidArgumentException(sprintf('Invalid join type `%s`', $type));
    }

    /**
     * Return null for custom join types supported by the query builder.
     */
    public static function tryResolve(string $type): ?self
    {
        $name = strtoupper(trim($type));
        if (preg_match('/^(LEFT|RIGHT|FULL)\s+OUTER$/', $name, $matches)) {
            $name = $matches[1];
        }

        return self::tryFrom($name);
    }
}
