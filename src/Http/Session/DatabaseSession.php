<?php
declare(strict_types=1);

/**
 * Database Session save handler. Allows saving session information into a model.
 *
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         2.0.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Http\Session;

use Cake\Http\ClockTrait;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Table;

use function Cake\Database\Expression\lessThan;

/**
 * DatabaseSession provides methods to be used with Session.
 */
class DatabaseSession extends AbstractSession
{
    use ClockTrait;
    use LocatorAwareTrait;

    /**
     * Reference to the table handling the session data
     */
    protected Table $table;

    /**
     * Number of seconds to mark the session as expired
     */
    protected int $timeout;

    /**
     * Map of session ids that existed when read.
     *
     * @var array<string, true>
     */
    protected array $existingIds = [];

    /**
     * Constructor. Looks at Session configuration information and
     * sets up the session model.
     *
     * @param array<string, mixed> $config The configuration for this engine. It requires the 'model'
     * key to be present corresponding to the Table to use for managing the sessions.
     */
    public function __construct(array $config = [])
    {
        if (isset($config['tableLocator'])) {
            $this->setTableLocator($config['tableLocator']);
        }
        $tableLocator = $this->getTableLocator();

        if (empty($config['model'])) {
            $config = $tableLocator->exists('Sessions') ? [] : ['table' => 'sessions', 'allowFallbackClass' => true];
            $this->table = $tableLocator->get('Sessions', $config);
        } else {
            $this->table = $tableLocator->get($config['model']);
        }

        $this->timeout = (int)ini_get('session.gc_maxlifetime');
    }

    /**
     * Set the timeout value for sessions.
     *
     * Primarily used in testing.
     *
     * @param int $timeout The timeout duration.
     * @return $this
     */
    public function setTimeout(int $timeout): static
    {
        $this->timeout = $timeout;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function validateId(string $id): bool
    {
        $pkField = $this->table->getPrimaryKey();
        assert(is_string($pkField));

        return $this->table->exists([$pkField => $id]);
    }

    /**
     * Method used to read from a database session.
     *
     * @param string $id ID that uniquely identifies session in database.
     * @return string|false Session data or false if it does not exist.
     */
    public function read(string $id): string|false
    {
        unset($this->existingIds[$id]);

        $pkField = $this->table->getPrimaryKey();
        assert(is_string($pkField));
        $result = $this->table
            ->unhydratedFind()
            ->select(['data'])
            ->where([$pkField => $id])
            ->first();

        if (!$result) {
            return '';
        }
        $this->existingIds[$id] = true;

        if (is_string($result['data'])) {
            return $result['data'];
        }

        $session = stream_get_contents($result['data']);

        if ($session === false) {
            return '';
        }

        return $session;
    }

    /**
     * Helper function called on write for database sessions.
     *
     * @param string $id ID that uniquely identifies session in database.
     * @param string $data The data to be saved.
     * @return bool True for successful write, false otherwise.
     */
    public function write(string $id, string $data): bool
    {
        if (!$id) {
            return false;
        }

        /** @var string $pkField */
        $pkField = $this->table->getPrimaryKey();
        $session = $this->table->newEntity([
            $pkField => $id,
            'data' => $data,
            'expires' => (int)$this->currentTime() + $this->timeout,
        ], ['patchableFields' => [$pkField => true]]);

        // If the session data existed at the beginning of the request,
        // only perform updates, so that concurrent requests don't
        // insert a session that was deleted by a concurrent request.
        if (isset($this->existingIds[$id])) {
            $session->setNew(false);
        }

        // A concurrent write can invalidate the snapshot taken by the existence check on MariaDB.
        return (bool)$this->table->save($session, ['atomic' => false]);
    }

    /**
     * Method called on the destruction of a database session.
     *
     * @param string $id ID that uniquely identifies session in database.
     * @return bool True for successful delete, false otherwise.
     */
    public function destroy(string $id): bool
    {
        /** @var string $pkField */
        $pkField = $this->table->getPrimaryKey();
        $this->table->deleteAll([$pkField => $id]);
        unset($this->existingIds[$id]);

        return true;
    }

    /**
     * Helper function called on gc for database sessions.
     *
     * @param int $max_lifetime Sessions that have not updated for the last maxlifetime seconds will be removed.
     * @return int|false The number of deleted sessions on success, or false on failure.
     */
    public function gc(int $max_lifetime): int|false
    {
        return $this->table->deleteAll(['expires' => lessThan((int)$this->currentTime())]);
    }
}
