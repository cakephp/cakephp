<?php
declare(strict_types=1);

/**
 * DatabaseSessionTest file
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
namespace Cake\Test\TestCase\Http\Session;

use Cake\Datasource\ConnectionManager;
use Cake\Http\Session\DatabaseSession;
use Cake\I18n\DateTime;
use Cake\ORM\Entity;
use Cake\ORM\Table;
use Cake\TestSuite\TestCase;

/**
 * Database session test.
 */
class DatabaseSessionTest extends TestCase
{
    protected array $fixtures = ['core.Sessions'];

    /**
     * @var \Cake\Http\Session\DatabaseSession
     */
    protected $storage;

    /**
     * @var \Cake\Chronos\Chronos|null
     */
    protected $testNow;

    /**
     * setUp
     */
    protected function setUp(): void
    {
        parent::setUp();
        static::setAppNamespace();
        $this->testNow = DateTime::getTestNow();
        $this->storage = new DatabaseSession();
    }

    /**
     * tearDown
     */
    protected function tearDown(): void
    {
        unset($this->storage);
        DateTime::setTestNow($this->testNow);
        parent::tearDown();
    }

    /**
     * test that constructor sets the right things up.
     */
    public function testConstructionSettings(): void
    {
        $this->getTableLocator()->clear();
        new DatabaseSession();

        $session = $this->getTableLocator()->get('Sessions');
        $this->assertInstanceOf(Table::class, $session);
        $this->assertSame('Sessions', $session->getAlias());
        $this->assertEquals(ConnectionManager::get('test'), $session->getConnection());
        $this->assertSame('sessions', $session->getTable());
    }

    /**
     * test opening the session
     */
    public function testOpen(): void
    {
        $this->assertTrue($this->storage->open('', ''));
    }

    /**
     * test write()
     */
    public function testWrite(): void
    {
        $result = $this->storage->write('foo', 'Some value');
        $this->assertTrue($result);

        $expires = $this->getTableLocator()->get('Sessions')->get('foo')->expires;
        $expected = DateTime::now()->getTimestamp() + (int)ini_get('session.gc_maxlifetime');
        $this->assertWithinRange($expected, $expires, 1);
    }

    public function testWriteExistingSessionWithoutTransaction(): void
    {
        $this->assertTrue($this->storage->write('foo', 'initial'));

        $sessions = $this->getTableLocator()->get('Sessions');
        $connection = $sessions->getConnection();
        $sessions->getEventManager()->on('Model.beforeSave', function () use ($connection): void {
            $this->assertFalse($connection->inTransaction());
        });

        $this->assertTrue($this->storage->write('foo', 'updated'));
        $this->assertSame('updated', $this->storage->read('foo'));
    }

    /**
     * testReadAndWriteWithDatabaseStorage method
     */
    public function testWriteEmptySessionId(): void
    {
        $result = $this->storage->write('', 'This is a Test');
        $this->assertFalse($result);
    }

    /**
     * Ensure that write() only performs updates on rows that existed when read() was used.
     */
    public function testWriteUpdateOnly(): void
    {
        // Seed the record
        $this->storage->write('update-me', 'session data');

        $result = $this->storage->read('update-me');
        $this->assertEquals('session data', $result);

        $this->assertTrue(
            $this->storage->write('update-me', 'updated data'),
            'Updating session that was read is successful',
        );
        $sessions = $this->getTableLocator()->get('Sessions');

        // Delete the session record to simulate a concurrent destroy/gc
        $record = $sessions->get('update-me');
        $sessions->delete($record);

        $this->assertTrue(
            $this->storage->write('update-me', 'rebuilt data'),
            'Updating session that was deleted will return true',
        );
        $record = $sessions->findById('update-me')->first();
        $this->assertNull($record, 'Record should not be recreated');
    }

    /**
     * test read()
     */
    public function testRead(): void
    {
        $this->storage->write('foo', 'Some value');

        $result = $this->storage->read('foo');
        $expected = 'Some value';
        $this->assertSame($expected, $result);

        $result = $this->storage->read('made up value');
        $this->assertSame('', $result);
    }

    /**
     * test blowing up the session.
     */
    public function testDestroy(): void
    {
        $this->assertTrue($this->storage->write('foo', 'Some value'));

        $this->assertTrue($this->storage->destroy('foo'), 'Destroy failed');
        $this->assertSame('', $this->storage->read('foo'), 'Value still present.');
        $this->assertTrue($this->storage->destroy('foo'), 'Destroy should always return true');
    }

    /**
     * test that destroyed sessions are restored by explicit write()
     */
    public function testDestroyThenWrite(): void
    {
        $id = 'session-id';
        $this->assertTrue($this->storage->write($id, 'Some value'));

        $this->assertTrue($this->storage->destroy($id), 'Destroy failed');
        $this->assertTrue($this->storage->write($id, 'updated data'));

        $sessions = $this->getTableLocator()->get('Sessions');
        $record = $sessions->get($id);
        $this->assertEquals(stream_get_contents($record->data), 'updated data', 'session should be recreated');
    }

    /**
     * test that closing a session
     */
    public function testCloseThenWrite(): void
    {
        $id = 'session-id';
        $this->assertTrue($this->storage->write($id, 'Some value'));

        $this->assertTrue($this->storage->close(), 'close should return true');
        $this->assertTrue($this->storage->write($id, 'updated data'), 'write after close will update');

        $sessions = $this->getTableLocator()->get('Sessions');
        $this->assertNotNull($sessions->findById($id)->first(), 'session is rebuilt');
    }

    /**
     * test the garbage collector
     */
    public function testGc(): void
    {
        $this->getTableLocator()->clear();

        $storage = new DatabaseSession();
        $storage->setTimeout(0);
        $storage->write('foo', 'Some value');

        DateTime::setTestNow(DateTime::now()->addSeconds(1));
        $storage->gc(0);
        $this->assertSame('', $storage->read('foo'));
    }

    /**
     * Tests serializing an entity
     */
    public function testSerializeEntity(): void
    {
        $entity = new Entity();
        $entity->value = 'something';
        $this->storage->write('key', serialize($entity));
        $data = $this->getTableLocator()->get('Sessions')->get('key')->data;
        $this->assertSame(serialize($entity), stream_get_contents($data));
    }

    /**
     * Test that the updateTimestamp method works.
     */
    public function testUpdateTimestamp(): void
    {
        $this->getTableLocator()->clear();

        $storage = new DatabaseSession();
        $storage->updateTimestamp('abc123', 'some data');
        $data = $this->getTableLocator()->get('Sessions')->get('abc123')->data;
        $this->assertEquals('some data', stream_get_contents($data));
    }

    public function testValidateId(): void
    {
        $this->getTableLocator()->clear();

        $storage = new DatabaseSession();
        $this->assertFalse($storage->validateId('not-defined'));

        $storage->write('is-defined', 'stuff');
        $this->assertTrue($storage->validateId('is-defined'));
    }
}
