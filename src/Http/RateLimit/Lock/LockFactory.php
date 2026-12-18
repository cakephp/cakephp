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

use Cake\Cache\CacheEngineInterface;
use Cake\Cache\Engine\FileEngine;
use Psr\SimpleCache\CacheInterface;

/**
 * Picks the lock implementation that matches a cache.
 *
 * @internal
 */
class LockFactory
{
    /**
     * @param \Psr\SimpleCache\CacheInterface $cache The cache holding the rate limit state.
     * @return \Cake\Http\RateLimit\Lock\LockInterface
     */
    public static function create(CacheInterface $cache): LockInterface
    {
        if ($cache instanceof FileEngine) {
            return new FileLock((string)$cache->getConfig('path'));
        }
        if ($cache instanceof CacheEngineInterface) {
            return new CacheLock($cache);
        }

        return new NullLock();
    }
}
