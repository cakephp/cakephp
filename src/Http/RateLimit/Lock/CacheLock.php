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
use Closure;
use Psr\SimpleCache\CacheInterface;

/**
 * Locks through `CacheEngineInterface::add()`, which is atomic on Redis, Memcached and APCu.
 *
 * The lock value carries its own expiry, because `add()` uses the engine duration as TTL.
 * A lock left behind by a crashed process is broken once that expiry has passed.
 *
 * @internal
 */
class CacheLock implements LockInterface
{
    protected const RETRY_MIN_MICROSECONDS = 500;

    protected const RETRY_MAX_MICROSECONDS = 2000;

    /**
     * @param \Cake\Cache\CacheEngineInterface&\Psr\SimpleCache\CacheInterface $cache The cache holding the rate limit state.
     * @param float $waitTimeout Seconds to wait for the lock before giving up.
     * @param int $ttl Seconds after which a lock left behind by a crashed process is broken.
     */
    public function __construct(
        protected CacheEngineInterface&CacheInterface $cache,
        protected float $waitTimeout = 1.0,
        protected int $ttl = 5,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function withLock(string $key, Closure $callback): mixed
    {
        // Hashed so that no identifier-derived state key can equal a lock key.
        $lockKey = 'rate_limit_lock_' . hash('xxh3', $key);
        $token = bin2hex(random_bytes(8));
        $deadline = microtime(true) + $this->waitTimeout;

        while (true) {
            $value = (time() + $this->ttl) . ':' . $token;
            if ($this->cache->add($lockKey, $value)) {
                break;
            }

            $held = $this->cache->get($lockKey);
            if (is_string($held) && (int)explode(':', $held, 2)[0] < time()) {
                $this->cache->delete($lockKey);

                continue;
            }

            if (microtime(true) >= $deadline) {
                return null;
            }
            usleep(random_int(static::RETRY_MIN_MICROSECONDS, static::RETRY_MAX_MICROSECONDS));
        }

        try {
            return $callback();
        } finally {
            if ($this->cache->get($lockKey) === $value) {
                $this->cache->delete($lockKey);
            }
        }
    }
}
