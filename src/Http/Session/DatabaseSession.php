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

    protected ?string $model = null;

    /**
     * Number of seconds to mark the session as expired
     */
    protected int $timeout;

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
        $this->model = empty($config['model']) ? null : $config['model'];
        $this->timeout = (int)ini_get('session.gc_maxlifetime');
    }

    /**
     * Resolve the table only once the worker has installed the request locator.
     */
    protected function getTable(): Table
    {
        if (isset($this->table)) {
            return $this->table;
        }
        $locator = $this->getTableLocator();
        if ($this->model !== null) {
            return $this->table = $locator->get($this->model);
        }
        $options = $locator->exists('Sessions') ? [] : ['table' => 'sessions', 'allowFallbackClass' => true];

        return $this->table = $locator->get('Sessions', $options);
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
        $pkField = $this->getTable()->getPrimaryKey();
        assert(is_string($pkField));

        return $this->getTable()->exists([$pkField => $id]);
    }

    /**
     * Method used to read from a database session.
     *
     * @param string $id ID that uniquely identifies session in database.
     * @return string|false Session data or false if it does not exist.
     */
    public function read(string $id): string|false
    {
        $pkField = $this->getTable()->getPrimaryKey();
        assert(is_string($pkField));
        $result = $this->getTable()
            ->unhydratedFind()
            ->select(['data'])
            ->where([$pkField => $id])
            ->first();

        if (!$result) {
            return '';
        }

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
        $pkField = $this->getTable()->getPrimaryKey();
        $session = $this->getTable()->newEntity([
            $pkField => $id,
            'data' => $data,
            'expires' => (int)$this->currentTime() + $this->timeout,
        ], ['patchableFields' => [$pkField => true]]);

        return (bool)$this->getTable()->save($session);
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
        $pkField = $this->getTable()->getPrimaryKey();
        $this->getTable()->deleteAll([$pkField => $id]);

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
        return $this->getTable()->deleteAll(['expires' => lessThan((int)$this->currentTime())]);
    }
}
