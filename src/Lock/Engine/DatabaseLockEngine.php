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
 * @since         5.5.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Lock\Engine;

use Cake\Database\Connection;
use Cake\Database\DriverFeatureEnum;
use Cake\Database\Exception\DatabaseException;
use Cake\Database\Schema\SchemaDialect;
use Cake\Datasource\ConnectionManager;
use Cake\Lock\AcquiredLock;
use Cake\Lock\Exception\LockException;
use Cake\Lock\LockEngine;
use PDOException;
use WeakMap;

/**
 * Lock engine using the named (advisory) locks of the database server.
 *
 * Named locks are not bound to tables or rows. They only block other
 * sessions asking for a lock with the same name.
 *
 * The connection's driver must support `DriverFeatureEnum::NAMED_LOCKS`. The SQL
 * comes from its schema dialect: `GET_LOCK()` on MySQL / MariaDB, advisory locks
 * on PostgreSQL and `sp_getapplock` on SQL Server. SQLite has no named locks;
 * as SQLite databases are local files, use the `FileLockEngine` instead.
 *
 * Locks are bound to the database session (connection) that acquired them.
 * They are released when they are explicitly released, when the acquired lock
 * is destroyed, or when the database connection is closed. Because of this:
 *
 * - The `ttl` is not enforced by the database. Locks do not expire on their own,
 *   but they can never outlive the session holding them. `refresh()` only checks
 *   that the lock is still held.
 * - If the connection is lost (and reconnected), all locks held by it are lost.
 *   The engine notices this the next time it checks the lock.
 * - With persistent connections (`'persistent' => true`) or driver level
 *   connection pooling (e.g. ODBC pooling of `pdo_sqlsrv` on Windows), closing
 *   the connection in PHP does not end the database session. A lock that is
 *   not released explicitly then stays held until the pooled session is reused
 *   or closed. Use a non-persistent connection for this engine.
 * - `forceRelease()` can only release locks held by this engine's connection.
 *   Locks held by other sessions cannot be released without ending that session.
 *
 * Database named locks are re-entrant for the session holding them. The locks
 * acquired through a connection are tracked per connection, so a resource cannot
 * be acquired twice through it, even by two engines sharing the connection.
 *
 * ### Configuration options:
 *
 * - `connection`: The connection name (from `ConnectionManager`) or a
 *   `Connection` instance to use (default: 'default').
 * - `prefix`: Prefix for lock names (default: 'lock_').
 * - `ttl`: Default TTL in seconds, informational only (default: 300).
 */
class DatabaseLockEngine extends LockEngine
{
    /**
     * Lock status: nobody holds the lock.
     *
     * @var int
     */
    protected const STATUS_FREE = 0;

    /**
     * Lock status: this engine's connection holds the lock.
     *
     * @var int
     */
    protected const STATUS_HELD = 1;

    /**
     * Lock status: another session holds the lock.
     *
     * @var int
     */
    protected const STATUS_HELD_BY_OTHER = 2;

    /**
     * Default configuration.
     *
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'connection' => 'default',
        'prefix' => 'lock_',
        'ttl' => 300,
    ];

    /**
     * The database connection holding the locks.
     *
     * @var \Cake\Database\Connection
     */
    protected Connection $connection;

    /**
     * Tokens of the locks held through each connection, keyed by lock name.
     *
     * @var \WeakMap<\Cake\Database\Connection, array<string, string>>|null
     */
    protected static ?WeakMap $heldLocks = null;

    /**
     * Initialize the database lock engine.
     *
     * @param array<string, mixed> $config Configuration options.
     * @return bool True if initialization was successful.
     * @throws \Cake\Lock\Exception\LockException When the connection is invalid or has no named locks.
     */
    public function init(array $config = []): bool
    {
        parent::init($config);

        $connection = $this->_config['connection'];
        if (is_string($connection)) {
            $connection = ConnectionManager::get($connection);
        }
        if (!$connection instanceof Connection) {
            throw new LockException(sprintf(
                'DatabaseLockEngine requires a `%s` instance, got `%s`.',
                Connection::class,
                get_debug_type($connection),
            ));
        }

        $driver = $connection->getDriver();
        if (!$driver->supports(DriverFeatureEnum::NAMED_LOCKS)) {
            throw new LockException(sprintf(
                'DatabaseLockEngine requires a database with named locks, '
                . 'which the `%s` driver does not support.',
                $driver::class,
            ));
        }

        $this->connection = $connection;

        return true;
    }

    /**
     * Get the connection used to hold locks.
     *
     * @return \Cake\Database\Connection
     */
    public function getConnection(): Connection
    {
        return $this->connection;
    }

    /**
     * Acquire a lock for the given resource without waiting.
     *
     * @param string $resource The resource identifier to lock.
     * @param int $ttl Time-to-live in seconds. Not enforced by the database.
     * @return \Cake\Lock\AcquiredLock|null Returns an AcquiredLock on success, null on failure.
     */
    public function acquire(string $resource, int $ttl = 300): ?AcquiredLock
    {
        return $this->acquireWithTimeout($resource, $ttl, 0);
    }

    /**
     * Acquire a lock, waiting up to $timeout seconds if necessary.
     *
     * Databases that can wait for a lock (MySQL, SQL Server) wait on the server,
     * so the lock is granted as soon as it is free and waiting sessions are served
     * in order. For the others (PostgreSQL), the engine retries every
     * $retryInterval milliseconds.
     *
     * @param string $resource The resource identifier to lock.
     * @param int $ttl Time-to-live in seconds. Not enforced by the database.
     * @param int $timeout Maximum time in seconds to wait for the lock.
     * @param int $retryInterval Milliseconds to wait between retry attempts.
     * @return \Cake\Lock\AcquiredLock|null Returns an AcquiredLock on success, null on timeout.
     */
    public function acquireBlocking(
        string $resource,
        int $ttl = 300,
        int $timeout = 10,
        int $retryInterval = 100,
    ): ?AcquiredLock {
        $deadline = microtime(true) + $timeout;

        while (true) {
            $wait = max(0, (int)round($deadline - microtime(true)));
            $lock = $this->acquireWithTimeout($resource, $ttl, $wait);
            if ($lock !== null) {
                return $lock;
            }

            // Only this process could release it, so waiting is pointless.
            if ($this->heldToken($this->key($resource)) !== null || microtime(true) >= $deadline) {
                return null;
            }

            usleep($retryInterval * 1000);
        }
    }

    /**
     * Acquire a lock, letting the server wait up to $timeout seconds.
     *
     * @param string $resource The resource identifier to lock.
     * @param int $ttl Time-to-live in seconds. Not enforced by the database.
     * @param int $timeout Seconds the server waits. Ignored by databases that cannot wait.
     * @return \Cake\Lock\AcquiredLock|null Returns an AcquiredLock on success, null on failure.
     */
    protected function acquireWithTimeout(string $resource, int $ttl, int $timeout): ?AcquiredLock
    {
        $name = $this->key($resource);
        if ($this->heldToken($name) !== null) {
            if ($this->status($name) !== static::STATUS_FREE) {
                return null;
            }
            // The lock was lost, e.g. because the connection was re-established.
            $this->forget($name);
        }

        try {
            $acquired = $this->fetchInt($this->dialect()->acquireLockSql($name, $timeout)) === 1;
        } catch (PDOException | DatabaseException) {
            return null;
        }

        if (!$acquired) {
            return null;
        }

        $token = $this->generateToken();
        $this->track($name, $token);

        return new AcquiredLock($resource, $token, $ttl, microtime(true), $this);
    }

    /**
     * Release a lock.
     *
     * @param \Cake\Lock\AcquiredLock $lock The lock instance to release.
     * @return bool True if the lock was released, false otherwise.
     */
    public function release(AcquiredLock $lock): bool
    {
        $name = $this->key($lock->getResource());
        if ($this->heldToken($name) !== $lock->getToken()) {
            return false;
        }

        return $this->releaseHeld($name);
    }

    /**
     * Check if a resource is currently locked by any session.
     *
     * @param string $resource The resource identifier to check.
     * @return bool True if the resource is locked, false otherwise.
     */
    public function isLocked(string $resource): bool
    {
        $status = $this->status($this->key($resource));

        return $status !== null && $status !== static::STATUS_FREE;
    }

    /**
     * Refresh a lock's TTL.
     *
     * Database named locks do not expire, so this only checks that the lock
     * is still held by this engine's connection.
     *
     * @param \Cake\Lock\AcquiredLock $lock The lock instance to refresh.
     * @param int|null $ttl Unused.
     * @return bool True if the lock is still held, false otherwise.
     */
    public function refresh(AcquiredLock $lock, ?int $ttl = null): bool
    {
        $name = $this->key($lock->getResource());
        if ($this->heldToken($name) !== $lock->getToken()) {
            return false;
        }

        return $this->status($name) === static::STATUS_HELD;
    }

    /**
     * Force release a lock without ownership verification.
     *
     * Database named locks can only be released by the session holding them.
     * A lock held by this engine's connection is released regardless of its token.
     * Locks held by other sessions cannot be released.
     *
     * @param string $resource The resource identifier to force release.
     * @return bool True if the resource is no longer locked, false otherwise.
     */
    public function forceRelease(string $resource): bool
    {
        $name = $this->key($resource);

        return match ($this->status($name)) {
            static::STATUS_FREE => true,
            static::STATUS_HELD => $this->releaseHeld($name),
            default => false,
        };
    }

    /**
     * Release a lock held by this engine's connection.
     *
     * When the release query fails, the lock stays tracked so it can be
     * released again later, e.g. after an aborted transaction is rolled back.
     *
     * @param string $name The lock name.
     * @return bool True if the lock was released, false otherwise.
     */
    protected function releaseHeld(string $name): bool
    {
        try {
            $released = $this->fetchInt($this->dialect()->releaseLockSql($name)) === 1;
        } catch (PDOException | DatabaseException) {
            return false;
        }

        // Either released, or the session didn't hold it anymore.
        $this->forget($name);

        return $released;
    }

    /**
     * Get the status of a lock, and stop tracking it when it was lost.
     *
     * @param string $name The lock name.
     * @return int|null One of the STATUS_* constants, null if the query failed.
     */
    protected function status(string $name): ?int
    {
        try {
            $status = $this->fetchInt($this->dialect()->lockStatusSql($name));
        } catch (PDOException | DatabaseException) {
            return null;
        }

        if ($status !== static::STATUS_HELD) {
            $this->forget($name);
        }

        return $status;
    }

    /**
     * Get the schema dialect generating the lock SQL.
     *
     * @return \Cake\Database\Schema\SchemaDialect
     */
    protected function dialect(): SchemaDialect
    {
        return $this->connection->getDriver()->schemaDialect();
    }

    /**
     * Execute a query and return the first column of the first row as an integer.
     *
     * @param array<mixed> $query An array of (sql, params).
     * @return int
     */
    protected function fetchInt(array $query): int
    {
        [$sql, $params] = $query;

        return (int)$this->connection->execute($sql, $params)->fetchColumn(0);
    }

    /**
     * Get the token of a lock held through this engine's connection.
     *
     * @param string $name The lock name.
     * @return string|null
     */
    protected function heldToken(string $name): ?string
    {
        return static::heldLocks()[$this->connection][$name] ?? null;
    }

    /**
     * Track a lock held through this engine's connection.
     *
     * @param string $name The lock name.
     * @param string $token The lock token.
     * @return void
     */
    protected function track(string $name, string $token): void
    {
        $held = static::heldLocks();
        $held[$this->connection] = [$name => $token] + ($held[$this->connection] ?? []);
    }

    /**
     * Stop tracking a lock.
     *
     * @param string $name The lock name.
     * @return void
     */
    protected function forget(string $name): void
    {
        $held = static::heldLocks();
        if (isset($held[$this->connection][$name])) {
            $locks = $held[$this->connection];
            unset($locks[$name]);
            $held[$this->connection] = $locks;
        }
    }

    /**
     * Get the map of held locks per connection.
     *
     * @return \WeakMap<\Cake\Database\Connection, array<string, string>>
     */
    protected static function heldLocks(): WeakMap
    {
        /** @var \WeakMap<\Cake\Database\Connection, array<string, string>> */
        return static::$heldLocks ??= new WeakMap();
    }
}
