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
 * @since         5.4.6
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Http\RateLimit\Lock;

use Closure;

/**
 * Runs the callback without locking.
 *
 * Used for caches that offer no atomic primitive, such as plain PSR-16 implementations.
 *
 * @internal
 */
class NullLock implements LockInterface
{
    /**
     * @inheritDoc
     */
    public function withLock(string $key, Closure $callback): mixed
    {
        return $callback();
    }
}
