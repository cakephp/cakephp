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
 * Serializes the read-modify-write of one rate limit key.
 *
 * @internal
 */
interface LockInterface
{
    /**
     * Run the callback while holding the lock for the given key.
     *
     * @template T
     * @param string $key The rate limit key.
     * @param \Closure(): T $callback The state transition.
     * @return T|null The callback result, or null if the lock could not be acquired in time.
     */
    public function withLock(string $key, Closure $callback): mixed;
}
