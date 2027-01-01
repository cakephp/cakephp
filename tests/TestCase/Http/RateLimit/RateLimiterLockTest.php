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
namespace Cake\Test\TestCase\Http\RateLimit;

use Cake\Cache\Cache;
use Cake\Cache\Engine\ArrayEngine;
use Cake\Cache\Engine\FileEngine;
use Cake\Http\RateLimit\FixedWindowRateLimiter;
use Cake\Http\RateLimit\Lock\CacheLock;
use Cake\Http\RateLimit\Lock\FileLock;
use Cake\Http\RateLimit\RateLimiterInterface;
use Cake\Http\RateLimit\SlidingWindowRateLimiter;
use Cake\Http\RateLimit\TokenBucketRateLimiter;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * Tests that rate limiters serialize concurrent attempts on the same key.
 */
class RateLimiterLockTest extends TestCase
{
    protected ArrayEngine $engine;

    public function setUp(): void
    {
        parent::setUp();

        $this->engine = new class extends ArrayEngine {
            public ?Closure $afterRead = null;

            public function get(string $key, mixed $default = null): mixed
            {
                $value = parent::get($key, $default);
                if ($this->afterRead !== null && !str_starts_with($key, 'rate_limit_lock_')) {
                    $callback = $this->afterRead;
                    $this->afterRead = null;
                    $callback();
                }

                return $value;
            }
        };
        Cache::setConfig('rate_limiter_lock_test', ['className' => $this->engine]);
    }

    public function tearDown(): void
    {
        parent::tearDown();
        DateTime::setTestNow();
        Cache::drop('rate_limiter_lock_test');
        Cache::drop('rate_limiter_lock_file_test');
    }

    /**
     * @return array<string, array{class-string<\Cake\Http\RateLimit\RateLimiterInterface>}>
     */
    public static function limiterProvider(): array
    {
        return [
            'fixed window' => [FixedWindowRateLimiter::class],
            'sliding window' => [SlidingWindowRateLimiter::class],
            'token bucket' => [TokenBucketRateLimiter::class],
        ];
    }

    /**
     * @param class-string<\Cake\Http\RateLimit\RateLimiterInterface> $class
     */
    protected function limiter(string $class, string $pool = 'rate_limiter_lock_test'): RateLimiterInterface
    {
        $cache = Cache::pool($pool);
        $limiter = new $class($cache);
        $lock = $cache instanceof FileEngine
            ? new FileLock($cache->getConfig('path'), 0.02)
            : new CacheLock($cache, 0.02);
        (new ReflectionProperty($limiter, 'lock'))->setValue($limiter, $lock);

        return $limiter;
    }

    /**
     * A second request arriving between the first request's read and write
     * must not be allowed on the state the first request already consumed.
     *
     * @param class-string<\Cake\Http\RateLimit\RateLimiterInterface> $class
     */
    #[DataProvider('limiterProvider')]
    public function testInterleavedAttemptIsNotOverAdmitted(string $class): void
    {
        $first = $this->limiter($class);
        $second = $this->limiter($class);

        $inner = null;
        $this->engine->afterRead = function () use ($second, &$inner): void {
            $inner = $second->attempt('user', 1, 60);
        };
        $outer = $first->attempt('user', 1, 60);

        $this->assertNotNull($inner);
        $allowed = (int)$outer['allowed'] + (int)$inner['allowed'];
        $this->assertSame(1, $allowed);
        $this->assertFalse($first->attempt('user', 1, 60)['allowed']);
    }

    /**
     * Same as above, with FileEngine and its flock() based lock.
     *
     * @param class-string<\Cake\Http\RateLimit\RateLimiterInterface> $class
     */
    #[DataProvider('limiterProvider')]
    public function testInterleavedAttemptIsNotOverAdmittedWithFileEngine(string $class): void
    {
        $engine = new class extends FileEngine {
            public ?Closure $afterRead = null;

            public function get(string $key, mixed $default = null): mixed
            {
                $value = parent::get($key, $default);
                if ($this->afterRead !== null) {
                    $callback = $this->afterRead;
                    $this->afterRead = null;
                    $callback();
                }

                return $value;
            }
        };
        Cache::setConfig('rate_limiter_lock_file_test', [
            'className' => $engine,
            'path' => TMP . 'cache' . DS . 'rate_limiter_lock' . DS,
        ]);
        Cache::pool('rate_limiter_lock_file_test')->clear();

        $first = $this->limiter($class, 'rate_limiter_lock_file_test');
        $second = $this->limiter($class, 'rate_limiter_lock_file_test');

        $inner = null;
        $engine->afterRead = function () use ($second, &$inner): void {
            $inner = $second->attempt('user', 1, 60);
        };
        $outer = $first->attempt('user', 1, 60);

        $this->assertNotNull($inner);
        $this->assertSame(1, (int)$outer['allowed'] + (int)$inner['allowed']);
        $this->assertFalse($first->attempt('user', 1, 60)['allowed']);
        $this->assertTrue($first->attempt('other', 1, 60)['allowed']);
    }

    /**
     * @param class-string<\Cake\Http\RateLimit\RateLimiterInterface> $class
     */
    #[DataProvider('limiterProvider')]
    public function testLockIsReleased(string $class): void
    {
        $limiter = $this->limiter($class);
        $this->assertTrue($limiter->attempt('user', 2, 60)['allowed']);
        $this->assertTrue($limiter->attempt('user', 2, 60)['allowed']);
        $this->assertFalse($limiter->attempt('user', 2, 60)['allowed']);

        $this->assertTrue($limiter->attempt('other', 2, 60)['allowed']);
    }

    /**
     * @param class-string<\Cake\Http\RateLimit\RateLimiterInterface> $class
     */
    #[DataProvider('limiterProvider')]
    public function testHeldLockDeniesAttempt(string $class): void
    {
        DateTime::setTestNow('2026-01-01 12:00:30');
        $limiter = $this->limiter($class);
        $window = (int)(DateTime::now()->getTimestamp() / 60) * 60;
        $key = $class === FixedWindowRateLimiter::class ? 'user_' . $window : 'user';
        $this->engine->set('rate_limit_lock_' . hash('xxh3', $key), (time() + 5) . ':other');

        $result = $limiter->attempt('user', 5, 60);
        $this->assertFalse($result['allowed']);
        $this->assertSame(0, $result['remaining']);

        $this->assertTrue($limiter->attempt('other', 5, 60)['allowed']);
    }

    /**
     * @param class-string<\Cake\Http\RateLimit\RateLimiterInterface> $class
     */
    #[DataProvider('limiterProvider')]
    public function testStaleLockIsBroken(string $class): void
    {
        DateTime::setTestNow('2026-01-01 12:00:30');
        $limiter = $this->limiter($class);
        $window = (int)(DateTime::now()->getTimestamp() / 60) * 60;
        $key = $class === FixedWindowRateLimiter::class ? 'user_' . $window : 'user';
        $this->engine->set('rate_limit_lock_' . hash('xxh3', $key), (time() - 1) . ':crashed');

        $this->assertTrue($limiter->attempt('user', 5, 60)['allowed']);
        $this->assertNull($this->engine->get('rate_limit_lock_' . hash('xxh3', $key)));
    }
}
