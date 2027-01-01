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
 * @since         5.3.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Http\RateLimit;

use Cake\Http\ClockTrait;
use Cake\Http\RateLimit\Lock\LockFactory;
use Cake\Http\RateLimit\Lock\LockInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * Fixed window rate limiter implementation
 */
class FixedWindowRateLimiter implements RateLimiterInterface
{
    use ClockTrait;

    /**
     * Cache instance
     *
     * @var \Psr\SimpleCache\CacheInterface
     */
    protected CacheInterface $cache;

    /**
     * Serializes state updates per key. Created on first use.
     *
     * @var \Cake\Http\RateLimit\Lock\LockInterface|null
     */
    protected ?LockInterface $lock = null;

    /**
     * Constructor
     *
     * @param \Psr\SimpleCache\CacheInterface $cache Cache instance
     */
    public function __construct(CacheInterface $cache)
    {
        $this->cache = $cache;
    }

    /**
     * @inheritDoc
     */
    public function attempt(string $identifier, int $limit, int $window, int $cost = 1): array
    {
        $now = (int)$this->currentTime();
        $windowStart = (int)($now / $window) * $window;
        $key = $identifier . '_' . $windowStart;
        $reset = $windowStart + $window;

        return $this->lock()->withLock($key, function () use ($key, $limit, $cost, $reset, $now): array {
            $count = (int)$this->cache->get($key, 0);
            $allowed = $count + $cost <= $limit;

            if ($allowed) {
                $count += $cost;
                $this->cache->set($key, $count, $reset - $now);
            }

            return [
                'allowed' => $allowed,
                'limit' => $limit,
                'remaining' => max(0, $limit - $count),
                'reset' => $reset,
            ];
        }) ?? ['allowed' => false, 'limit' => $limit, 'remaining' => 0, 'reset' => $reset];
    }

    /**
     * @inheritDoc
     */
    public function reset(string $identifier): void
    {
        $now = (int)$this->currentTime();
        $window = 3600; // Assume max window of 1 hour for reset
        $windowStart = (int)($now / $window) * $window;
        $this->cache->delete($identifier . '_' . $windowStart);
    }

    /**
     * Get the lock that matches the cache.
     *
     * @return \Cake\Http\RateLimit\Lock\LockInterface
     */
    protected function lock(): LockInterface
    {
        return $this->lock ??= LockFactory::create($this->cache);
    }
}
