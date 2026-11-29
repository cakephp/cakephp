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
namespace Cake\Http\RateLimit;

use Cake\Cache\CacheEngineInterface;
use Cake\Cache\Engine\FileEngine;
use Closure;

/**
 * Serializes the read-modify-write of one rate limit key across processes.
 *
 * FileEngine pools lock with flock(). Other engines lock through
 * `CacheEngineInterface::add()`, which is atomic on Redis, Memcached and APCu.
 * Plain PSR-16 caches run unlocked.
 */
trait CacheLockTrait
{
    /**
     * Seconds to wait for the lock before the attempt is denied.
     *
     * @var float
     */
    protected float $lockTimeout = 1.0;

    /**
     * Seconds after which a lock left behind by a crashed process is broken.
     *
     * @var int
     */
    protected int $lockTtl = 5;

    /**
     * Run the callback while holding the lock for the given key.
     *
     * @template T
     * @param string $key The rate limit key.
     * @param \Closure(): T $callback The state transition.
     * @return T|null The callback result, or null if the lock could not be acquired.
     */
    protected function withLock(string $key, Closure $callback): mixed
    {
        if ($this->cache instanceof FileEngine) {
            return $this->withFileLock($this->cache, $key, $callback);
        }
        if (!$this->cache instanceof CacheEngineInterface) {
            return $callback();
        }

        // Hashed so that no identifier-derived state key can equal a lock key.
        $lockKey = 'rate_limit_lock_' . hash('xxh3', $key);
        $token = bin2hex(random_bytes(8));
        $deadline = microtime(true) + $this->lockTimeout;

        while (true) {
            $value = (time() + $this->lockTtl) . ':' . $token;
            if ($this->cache->add($lockKey, $value)) {
                break;
            }

            // add() uses the engine duration as TTL, so expire stale locks ourselves.
            $held = $this->cache->get($lockKey);
            if (is_string($held) && (int)strstr($held, ':', true) < time()) {
                $this->cache->delete($lockKey);

                continue;
            }

            if (microtime(true) >= $deadline) {
                return null;
            }
            usleep(random_int(500, 2000));
        }

        try {
            return $callback();
        } finally {
            if ($this->cache->get($lockKey) === $value) {
                $this->cache->delete($lockKey);
            }
        }
    }

    /**
     * Lock with flock() on one of 256 lock files next to the cache files.
     *
     * The OS releases the lock when the process dies, so no stale lock handling is needed.
     *
     * @template T
     * @param \Cake\Cache\Engine\FileEngine $engine The file cache engine.
     * @param string $key The rate limit key.
     * @param \Closure(): T $callback The state transition.
     * @return T|null The callback result, or null if the lock could not be acquired.
     */
    protected function withFileLock(FileEngine $engine, string $key, Closure $callback): mixed
    {
        $stripe = substr(hash('xxh3', $key), 0, 2);
        $path = $engine->getConfig('path') . 'rate_limit_lock_' . $stripe;
        $handle = fopen($path, 'c');
        if ($handle === false) {
            return null;
        }

        try {
            $deadline = microtime(true) + $this->lockTimeout;
            while (!flock($handle, LOCK_EX | LOCK_NB)) {
                if (microtime(true) >= $deadline) {
                    return null;
                }
                usleep(random_int(500, 2000));
            }

            try {
                return $callback();
            } finally {
                flock($handle, LOCK_UN);
            }
        } finally {
            fclose($handle);
        }
    }
}
