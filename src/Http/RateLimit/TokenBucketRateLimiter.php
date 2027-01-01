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
 * Token bucket rate limiter implementation
 */
class TokenBucketRateLimiter implements RateLimiterInterface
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
        $attempt = fn(): array => $this->attemptLocked($identifier, $limit, $window, $cost);

        return $this->lock()->withLock($identifier, $attempt)
            ?? [
                'allowed' => false,
                'limit' => $limit,
                'remaining' => 0,
                'reset' => (int)$this->currentTime() + $window,
            ];
    }

    /**
     * Apply the attempt to the stored state. Callers must hold the lock for the identifier.
     *
     * @param string $identifier Unique identifier
     * @param int $limit Maximum requests allowed
     * @param int $window Time window in seconds
     * @param int $cost Cost of this request
     * @return array{allowed: bool, limit: int, remaining: int, reset: int}
     */
    protected function attemptLocked(string $identifier, int $limit, int $window, int $cost): array
    {
        $now = $this->currentTime();
        $key = $identifier;

        $data = $this->cache->get($identifier, [
            'tokens' => $limit,
            'last_update' => $now,
        ]);

        // Refill tokens based on time elapsed
        $elapsed = $now - $data['last_update'];
        $refillRate = $limit / $window;
        $tokensToAdd = $elapsed * $refillRate;

        $data['tokens'] = min($limit, $data['tokens'] + $tokensToAdd);
        $data['last_update'] = $now;

        $allowed = $data['tokens'] >= $cost;

        if ($allowed) {
            $data['tokens'] -= $cost;
        }

        $this->cache->set($key, $data, $window);

        // Calculate when bucket will be full
        $tokensNeeded = $limit - $data['tokens'];
        $secondsToFull = $tokensNeeded / $refillRate;
        $reset = (int)($now + $secondsToFull);

        return [
            'allowed' => $allowed,
            'limit' => $limit,
            'remaining' => (int)$data['tokens'],
            'reset' => $reset,
        ];
    }

    /**
     * @inheritDoc
     */
    public function reset(string $identifier): void
    {
        $this->cache->delete($identifier);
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
