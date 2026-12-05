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
use Cake\Database\Driver\Mysql;
use Cake\Database\Driver\Postgres;
use Cake\Database\Driver\Sqlserver;
use Cake\Database\Exception\DatabaseException;
use Cake\Datasource\ConnectionManager;
use Cake\Lock\AcquiredLock;
use Cake\Lock\Exception\LockException;
use Cake\Lock\LockEngine;
use PDOException;

/**
 * Lock engine using the named (advisory) locks of the database server.
 *
 * Named locks are not bound to tables or rows. They only block other
 * sessions asking for a lock with the same name.
 *
 * Supported databases and the functions used:
 *
 * - MySQL / MariaDB: `GET_LOCK()`, `RELEASE_LOCK()` and `IS_FREE_LOCK()`.
 * - PostgreSQL: `pg_try_advisory_lock()`, `pg_advisory_unlock()` and the `pg_locks` view.
 * - SQL Server: `sp_getapplock`, `sp_releaseapplock` and `APPLOCK_TEST()`.
 *
 * SQLite has no named locks and is not supported. As SQLite databases are
 * local files, use the `FileLockEngine` instead.
 *
 * Locks are bound to the database session (connection) that acquired them.
 * They are released when they are explicitly released, when the acquired lock
 * is destroyed, or when the database connection is closed. Because of this:
 *
 * - The `ttl` is not enforced by the database. Locks do not expire on their own,
 *   but they can never outlive the process holding them. `refresh()` is a no-op.
 * - If the connection is lost (and reconnected), all locks held by it are lost.
 * - With persistent connections (`'persistent' => true`) or driver level
 *   connection pooling (e.g. ODBC pooling of `pdo_sqlsrv` on Windows), closing
 *   the connection in PHP does not end the database session. A lock that is
 *   not released explicitly then stays held until the pooled session is reused
 *   or closed. Use a non-persistent connection for this engine.
 * - `forceRelease()` can only release locks held by this engine's connection.
 *   Locks held by other sessions cannot be released without ending that session.
 *
 * MySQL lock names are global to the server, so the database name is part of
 * the lock name. `acquireBlocking()` waits on the server for MySQL and SQL Server,
 * and retries for PostgreSQL.
 *
 * Database named locks are re-entrant for the session holding them. This
 * engine tracks the locks it holds so a resource cannot be acquired twice
 * through the same engine instance, matching the behavior of the other engines.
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
     * Maximum lock name length supported by MySQL / MariaDB.
     *
     * @var int
     */
    protected const MYSQL_MAX_NAME_LENGTH = 64;

    /**
     * Maximum lock resource length supported by SQL Server.
     *
     * @var int
     */
    protected const SQLSERVER_MAX_NAME_LENGTH = 255;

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
     * Tokens of the locks currently held by this engine, keyed by resource.
     *
     * @var array<string, string>
     */
    protected array $held = [];

    /**
     * Initialize the database lock engine.
     *
     * @param array<string, mixed> $config Configuration options.
     * @return bool True if initialization was successful.
     * @throws \Cake\Lock\Exception\LockException When the connection is invalid or the driver is not supported.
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
        if (
            !$driver instanceof Mysql &&
            !$driver instanceof Postgres &&
            !$driver instanceof Sqlserver
        ) {
            throw new LockException(sprintf(
                'DatabaseLockEngine does not support the `%s` driver. '
                . 'Supported drivers are MySQL, MariaDB, PostgreSQL and SQL Server.',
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
     * MySQL and SQL Server wait for the lock on the server, so the lock is
     * granted as soon as it is free and waiting sessions are served in order.
     * PostgreSQL has no advisory lock function with a timeout and retries
     * every $retryInterval milliseconds instead.
     *
     * @param string $resource The resource identifier to lock.
     * @param int $ttl Time-to-live in seconds. Not enforced by the database.
     * @param int $timeout Maximum time in seconds to wait for the lock.
     * @param int $retryInterval Milliseconds to wait between retry attempts. PostgreSQL only.
     * @return \Cake\Lock\AcquiredLock|null Returns an AcquiredLock on success, null on timeout.
     */
    public function acquireBlocking(
        string $resource,
        int $ttl = 300,
        int $timeout = 10,
        int $retryInterval = 100,
    ): ?AcquiredLock {
        // Only this process could release it, so waiting is pointless.
        if (isset($this->held[$resource])) {
            return null;
        }

        if ($this->isPostgres()) {
            return parent::acquireBlocking($resource, $ttl, $timeout, $retryInterval);
        }

        return $this->acquireWithTimeout($resource, $ttl, max(0, $timeout));
    }

    /**
     * Acquire a lock, letting the server wait up to $timeout seconds.
     *
     * @param string $resource The resource identifier to lock.
     * @param int $ttl Time-to-live in seconds. Not enforced by the database.
     * @param int $timeout Seconds to wait. Ignored by PostgreSQL, which never waits.
     * @return \Cake\Lock\AcquiredLock|null Returns an AcquiredLock on success, null on failure.
     */
    protected function acquireWithTimeout(string $resource, int $ttl, int $timeout): ?AcquiredLock
    {
        $key = $this->key($resource);
        if (isset($this->held[$resource])) {
            return null;
        }

        try {
            $acquired = match (true) {
                $this->isMysql() => $this->fetchInt(
                    'SELECT GET_LOCK(?, ?)',
                    [$this->mysqlName($key), $timeout],
                    ['string', 'integer'],
                ) === 1,
                $this->isPostgres() => $this->fetchBool(
                    'SELECT pg_try_advisory_lock(CAST(? AS BIGINT))',
                    [$this->postgresKey($key)],
                ),
                default => $this->fetchInt(
                    'SET NOCOUNT ON; DECLARE @result INT; '
                    . "EXEC @result = sp_getapplock @Resource = ?, @LockMode = 'Exclusive', "
                    . "@LockOwner = 'Session', @LockTimeout = ?; "
                    . 'SELECT @result',
                    [$this->sqlserverName($key), $timeout * 1000],
                    ['string', 'integer'],
                ) >= 0,
            };
        } catch (PDOException | DatabaseException) {
            return null;
        }

        if (!$acquired) {
            return null;
        }

        $token = $this->generateToken();
        $this->held[$resource] = $token;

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
        $resource = $lock->getResource();
        if (($this->held[$resource] ?? null) !== $lock->getToken()) {
            return false;
        }

        return $this->releaseHeld($resource);
    }

    /**
     * Check if a resource is currently locked by any session.
     *
     * @param string $resource The resource identifier to check.
     * @return bool True if the resource is locked, false otherwise.
     */
    public function isLocked(string $resource): bool
    {
        $key = $this->key($resource);
        if (isset($this->held[$resource])) {
            return true;
        }

        try {
            if ($this->isMysql()) {
                return $this->fetchInt('SELECT IS_FREE_LOCK(?)', [$this->mysqlName($key)]) === 0;
            }

            if ($this->isPostgres()) {
                $id = $this->postgresKey($key);

                // Session level advisory locks on a bigint key are listed with the
                // upper 32 bits in classid, the lower 32 bits in objid and objsubid = 1.
                return $this->fetchInt(
                    'SELECT COUNT(*) FROM pg_locks '
                    . "WHERE locktype = 'advisory' AND granted "
                    . 'AND database = (SELECT oid FROM pg_database WHERE datname = current_database()) '
                    . 'AND classid::BIGINT = CAST(? AS BIGINT) AND objid::BIGINT = CAST(? AS BIGINT) '
                    . 'AND objsubid = 1',
                    [($id >> 32) & 0xFFFFFFFF, $id & 0xFFFFFFFF],
                ) > 0;
            }

            return $this->fetchInt(
                "SELECT APPLOCK_TEST('public', ?, 'Exclusive', 'Session')",
                [$this->sqlserverName($key)],
            ) === 0;
        } catch (PDOException | DatabaseException) {
            return false;
        }
    }

    /**
     * Refresh a lock's TTL.
     *
     * Database named locks do not expire, so this only verifies
     * that the lock is still held by this engine.
     *
     * @param \Cake\Lock\AcquiredLock $lock The lock instance to refresh.
     * @param int|null $ttl Unused.
     * @return bool True if the lock is still held, false otherwise.
     */
    public function refresh(AcquiredLock $lock, ?int $ttl = null): bool
    {
        return ($this->held[$lock->getResource()] ?? null) === $lock->getToken();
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
        if (isset($this->held[$resource])) {
            return $this->releaseHeld($resource);
        }

        return !$this->isLocked($resource);
    }

    /**
     * Release a lock held by this engine.
     *
     * @param string $resource The resource identifier.
     * @return bool True if the lock was released, false otherwise.
     */
    protected function releaseHeld(string $resource): bool
    {
        $key = $this->key($resource);
        unset($this->held[$resource]);

        try {
            return match (true) {
                $this->isMysql() => $this->fetchInt(
                    'SELECT RELEASE_LOCK(?)',
                    [$this->mysqlName($key)],
                ) === 1,
                $this->isPostgres() => $this->fetchBool(
                    'SELECT pg_advisory_unlock(CAST(? AS BIGINT))',
                    [$this->postgresKey($key)],
                ),
                default => $this->fetchInt(
                    'SET NOCOUNT ON; DECLARE @result INT; '
                    . "EXEC @result = sp_releaseapplock @Resource = ?, @LockOwner = 'Session'; "
                    . 'SELECT @result',
                    [$this->sqlserverName($key)],
                ) >= 0,
            };
        } catch (PDOException | DatabaseException) {
            return false;
        }
    }

    /**
     * Get the MySQL lock name for a key.
     *
     * The name contains the database name, so applications sharing a
     * MySQL server do not block each other. Names longer than the
     * supported maximum are hashed.
     *
     * @param string $key The prefixed lock key.
     * @return string
     */
    protected function mysqlName(string $key): string
    {
        // MySQL lock names are server-wide, PostgreSQL and SQL Server locks are per database.
        $key = ($this->connection->config()['database'] ?? '') . ':' . $key;
        if (strlen($key) <= static::MYSQL_MAX_NAME_LENGTH) {
            return $key;
        }

        return substr($key, 0, static::MYSQL_MAX_NAME_LENGTH - 41) . '_' . sha1($key);
    }

    /**
     * Get the SQL Server lock resource name for a key.
     *
     * Names longer than the supported maximum are hashed.
     *
     * @param string $key The prefixed lock key.
     * @return string
     */
    protected function sqlserverName(string $key): string
    {
        if (strlen($key) <= static::SQLSERVER_MAX_NAME_LENGTH) {
            return $key;
        }

        return substr($key, 0, static::SQLSERVER_MAX_NAME_LENGTH - 41) . '_' . sha1($key);
    }

    /**
     * Get the 64 bit PostgreSQL advisory lock key for a lock key.
     *
     * @param string $key The prefixed lock key.
     * @return int
     */
    protected function postgresKey(string $key): int
    {
        $unpacked = unpack('J', substr(sha1($key, true), 0, 8));
        assert($unpacked !== false);

        return (int)$unpacked[1];
    }

    /**
     * Check whether the connection uses MySQL or MariaDB.
     *
     * @return bool
     */
    protected function isMysql(): bool
    {
        return $this->connection->getDriver() instanceof Mysql;
    }

    /**
     * Check whether the connection uses PostgreSQL.
     *
     * @return bool
     */
    protected function isPostgres(): bool
    {
        return $this->connection->getDriver() instanceof Postgres;
    }

    /**
     * Execute a query and return the first column of the first row as an integer.
     *
     * @param string $sql The SQL to execute.
     * @param array<int, mixed> $params The query parameters.
     * @param array<int, string> $types The parameter types.
     * @return int|null Null if the database returned NULL.
     */
    protected function fetchInt(string $sql, array $params, array $types = []): ?int
    {
        $value = $this->connection->execute($sql, $params, $types)->fetchColumn(0);

        return $value === null || $value === false ? null : (int)$value;
    }

    /**
     * Execute a query and return the first column of the first row as a boolean.
     *
     * @param string $sql The SQL to execute.
     * @param array<int, mixed> $params The query parameters.
     * @return bool
     */
    protected function fetchBool(string $sql, array $params): bool
    {
        $value = $this->connection->execute($sql, $params)->fetchColumn(0);

        return in_array($value, [true, 't', 1, '1'], true);
    }
}
