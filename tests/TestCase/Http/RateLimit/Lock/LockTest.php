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
namespace Cake\Test\TestCase\Http\RateLimit\Lock;

use Cake\Cache\Engine\ArrayEngine;
use Cake\Cache\Engine\FileEngine;
use Cake\Http\RateLimit\Lock\CacheLock;
use Cake\Http\RateLimit\Lock\FileLock;
use Cake\Http\RateLimit\Lock\LockFactory;
use Cake\Http\RateLimit\Lock\NullLock;
use Cake\TestSuite\TestCase;
use Psr\SimpleCache\CacheInterface;

class LockTest extends TestCase
{
    protected string $path;

    public function setUp(): void
    {
        parent::setUp();
        $this->path = TMP . 'cache' . DS . 'rate_limit_lock_test' . DS;
        if (!is_dir($this->path)) {
            mkdir($this->path, 0777, true);
        }
    }

    public function testFactoryPicksLockForCache(): void
    {
        $file = new FileEngine();
        $file->init(['path' => $this->path]);
        $array = new ArrayEngine();
        $array->init();
        $psr = $this->createStub(CacheInterface::class);

        $this->assertInstanceOf(FileLock::class, LockFactory::create($file));
        $this->assertInstanceOf(CacheLock::class, LockFactory::create($array));
        $this->assertInstanceOf(NullLock::class, LockFactory::create($psr));
    }

    public function testNullLockRunsCallback(): void
    {
        $this->assertSame('ok', (new NullLock())->withLock('key', fn() => 'ok'));
    }

    public function testCacheLockMalformedValueIsTreatedAsStale(): void
    {
        $cache = new ArrayEngine();
        $cache->init();
        $cache->set('rate_limit_lock_' . hash('xxh3', 'key'), 'garbage');

        $this->assertSame('ok', (new CacheLock($cache, 0.02))->withLock('key', fn() => 'ok'));
    }

    public function testFileLockIsExclusive(): void
    {
        $outer = new FileLock($this->path, 0.02);
        $inner = new FileLock($this->path, 0.02);

        $result = $outer->withLock('key', fn() => $inner->withLock('key', fn() => 'inner'));

        $this->assertNull($result);
        $this->assertSame('free', $inner->withLock('key', fn() => 'free'));
    }

    /**
     * A handle opened before FileEngine::clear() unlinked the lock file points at a file
     * nobody else locks. Locking it must not count; the lock has to move to the current file.
     */
    public function testFileLockRetriesWhenFileWasUnlinked(): void
    {
        $this->skipIf(DS === '\\', 'Windows does not unlink files that are still open.');

        $path = $this->path . 'rate_limit_lock_' . substr(hash('xxh3', 'key'), 0, 2);
        $stale = fopen($path, 'c');
        unlink($path);
        $current = fopen($path, 'c');
        flock($current, LOCK_EX);

        $lock = new class ($this->path, 0.02, $stale) extends FileLock {
            /**
             * @param resource|null $stale
             */
            public function __construct(string $path, float $waitTimeout, public mixed $stale)
            {
                parent::__construct($path, $waitTimeout);
            }

            protected function open(string $path): mixed
            {
                $handle = $this->stale ?? parent::open($path);
                $this->stale = null;

                return $handle;
            }
        };

        try {
            $this->assertNull($lock->withLock('key', fn() => 'ran'));
        } finally {
            flock($current, LOCK_UN);
            fclose($current);
        }
        $this->assertSame('ran', $lock->withLock('key', fn() => 'ran'));
    }
}
