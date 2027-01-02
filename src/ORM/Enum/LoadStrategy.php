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
namespace Cake\ORM\Enum;

use InvalidArgumentException;

/**
 * How associated records are fetched.
 */
enum LoadStrategy: string
{
    case JOIN = 'join';
    case SELECT = 'select';
    case SUBQUERY = 'subquery';

    /**
     * Resolve a strategy supplied in an association or query options array.
     *
     * @throws \InvalidArgumentException If the strategy is unknown.
     */
    public static function resolve(self|string $strategy): self
    {
        if ($strategy instanceof self) {
            return $strategy;
        }

        return self::tryFrom($strategy)
            ?? throw new InvalidArgumentException(sprintf('Invalid strategy `%s` was provided.', $strategy));
    }
}
