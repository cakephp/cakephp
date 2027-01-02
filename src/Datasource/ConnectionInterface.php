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
 * @since         3.1.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Datasource;

use Psr\SimpleCache\CacheInterface;

/**
 * This interface defines the methods you can depend on in a connection.
 */
interface ConnectionInterface
{
    public const string ROLE_WRITE = 'write';

    public const string ROLE_READ = 'read';

    /**
     * Gets the driver instance.
     */
    public function getDriver(string $role = self::ROLE_WRITE): object;

    /**
     * @param \Psr\SimpleCache\CacheInterface $cacher Cacher object
     * @return $this
     */
    public function setCacher(CacheInterface $cacher): static;

    /**
     * @return \Psr\SimpleCache\CacheInterface $cacher Cacher object
     */
    public function getCacher(): CacheInterface;

    /**
     * Get the configuration name for this connection.
     */
    public function configName(): string;

    /**
     * Get the configuration data used to create the connection.
     *
     * @return array<string, mixed>
     */
    public function config(): array;

    /**
     * Checks if a transaction is running.
     *
     * Datasources without transaction support return false.
     */
    public function inTransaction(): bool;

    /**
     * Rollback current transaction.
     *
     * @param bool|null $toBeginning Whether to roll back the outermost transaction instead of only the
     *   innermost nested one. The connection chooses when null.
     * @return bool False when no transaction is running.
     */
    public function rollback(?bool $toBeginning = null): bool;
}
