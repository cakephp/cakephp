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
 * Locks with flock() on one of 256 lock files in the FileEngine cache path.
 *
 * The OS releases the lock when the process dies, so no stale lock handling is needed.
 *
 * This only serializes processes on the same host. FileEngine state is per host anyway,
 * so several servers each enforce their own limit. flock() is also unreliable on network
 * file systems such as NFS; use Redis or Memcached for shared or multi-server setups.
 *
 * @internal
 */
class FileLock implements LockInterface
{
    protected const RETRY_MIN_MICROSECONDS = 500;

    protected const RETRY_MAX_MICROSECONDS = 2000;

    /**
     * @param string $directory The cache directory, with trailing separator.
     * @param float $waitTimeout Seconds to wait for the lock before giving up.
     */
    public function __construct(
        protected string $directory,
        protected float $waitTimeout = 1.0,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function withLock(string $key, Closure $callback): mixed
    {
        $path = $this->directory . 'rate_limit_lock_' . substr(hash('xxh3', $key), 0, 2);
        $deadline = microtime(true) + $this->waitTimeout;

        while (true) {
            $handle = $this->open($path);
            if ($handle === false) {
                return null;
            }

            while (!flock($handle, LOCK_EX | LOCK_NB)) {
                if (microtime(true) >= $deadline) {
                    fclose($handle);

                    return null;
                }
                usleep(random_int(static::RETRY_MIN_MICROSECONDS, static::RETRY_MAX_MICROSECONDS));
            }

            // FileEngine::clear() with an empty prefix can unlink the lock file between fopen() and
            // flock(). A lock on an unlinked file serializes nothing, so retry on the current one.
            clearstatcache(true, $path);
            // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
            $current = @stat($path);
            $held = fstat($handle);
            if ($current !== false && $held !== false && $current['ino'] === $held['ino']) {
                break;
            }
            flock($handle, LOCK_UN);
            fclose($handle);
            if (microtime(true) >= $deadline) {
                return null;
            }
        }

        try {
            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Open the lock file, creating it if needed.
     *
     * @param string $path The lock file path.
     * @return resource|false
     */
    protected function open(string $path): mixed
    {
        // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
        $handle = @fopen($path, 'c');

        return $handle;
    }
}
