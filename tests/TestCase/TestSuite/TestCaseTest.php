<?php
declare(strict_types=1);

/**
 * CakePHP : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP Project
 * @since         1.2.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\TestSuite;

use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Event\Event;
use Cake\Event\EventList;
use Cake\Event\EventManager;
use Cake\ORM\Entity;
use Cake\ORM\Table;
use Cake\Routing\Exception\MissingRouteException;
use Cake\Routing\Router;
use Cake\Test\Fixture\FixturizedTestCase;
use Cake\Test\Fixture\StateChangingTestCase;
use Cake\TestSuite\TestCase;
use Exception;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use PHPUnit\Framework\TestStatus\Skipped;
use PHPUnit\Framework\TestStatus\Success;
use PHPUnit\Runner\Version;
use TestApp\Model\Entity\Tag;
use TestApp\Model\Table\PostsTable;
use TestApp\Model\Table\SecondaryPostsTable;
use TestPlugin\Model\Entity\Author;
use TestPlugin\Model\Table\AuthorsTable;
use TestPlugin\Model\Table\TestPluginCommentsTable;

use function Cake\Core\deprecationWarning;

/**
 * TestCaseTest
 */
#[AllowMockObjectsWithoutExpectations]
class TestCaseTest extends TestCase
{
    /**
     * Removes connection aliases created by the test.
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        ConnectionManager::dropAlias('secondary');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearPlugins();
    }

    /**
     * tests trying to assertEventFired without configuring an event list
     */
    public function testEventFiredMisconfiguredEventList(): void
    {
        $this->expectException(AssertionFailedError::class);
        $manager = EventManager::instance();
        $this->assertEventFired('my.event', $manager);
    }

    /**
     * tests trying to assertEventFired without configuring an event list
     */
    public function testEventFiredWithMisconfiguredEventList(): void
    {
        $this->expectException(AssertionFailedError::class);
        $manager = EventManager::instance();
        $this->assertEventFiredWith('my.event', 'some', 'data', $manager);
    }

    /**
     * tests assertEventFiredWith
     */
    public function testEventFiredWith(): void
    {
        $manager = EventManager::instance();
        $manager->setEventList(new EventList());
        $manager->trackEvents(true);

        $event = new Event('my.event', $this, [
            'some' => 'data',
        ]);
        $manager->dispatch($event);
        $this->assertEventFiredWith('my.event', 'some', 'data');

        $manager = new EventManager();
        $manager->setEventList(new EventList());
        $manager->trackEvents(true);

        $event = new Event('my.event', $this, [
            'other' => 'data',
        ]);
        $manager->dispatch($event);
        $this->assertEventFiredWith('my.event', 'other', 'data', $manager);
    }

    /**
     * tests assertEventFired
     */
    public function testEventFired(): void
    {
        $manager = EventManager::instance();
        $manager->setEventList(new EventList());
        $manager->trackEvents(true);

        $event = new Event('my.event');
        $manager->dispatch($event);
        $this->assertEventFired('my.event');

        $manager = new EventManager();
        $manager->setEventList(new EventList());
        $manager->trackEvents(true);

        $event = new Event('my.event');
        $manager->dispatch($event);
        $this->assertEventFired('my.event', $manager);
    }

    /**
     * Test that plugins loaded during a test are unloaded after it.
     */
    #[WithoutErrorHandler]
    public function testPluginsAreRestoredAfterTest(): void
    {
        $before = Plugin::loaded();

        $test = new StateChangingTestCase('testLoadPluginAndLogger');
        $test->run();

        $this->assertTrue($test->status()->isSuccess(), $test->status()->message());
        $this->assertSame($before, Plugin::loaded());
    }

    /**
     * Test that plugins loaded before a test stay loaded when the test loads others.
     */
    #[WithoutErrorHandler]
    public function testPluginsLoadedBeforeTestAreKept(): void
    {
        $this->loadPlugins(['TestPluginTwo']);
        $plugin = Plugin::getCollection()->get('TestPluginTwo');

        $test = new StateChangingTestCase('testLoadPluginAndLogger');
        $test->run();

        $this->assertTrue($test->status()->isSuccess(), $test->status()->message());
        $this->assertSame(['TestPluginTwo'], Plugin::loaded());
        $this->assertSame($plugin, Plugin::getCollection()->get('TestPluginTwo'));
    }

    /**
     * testSkipIf
     */
    #[WithoutErrorHandler]
    public function testSkipIf(): void
    {
        $test = new FixturizedTestCase('testSkipIfTrue');
        $test->run();
        $result = $test->status();
        $this->assertInstanceOf(Skipped::class, $result);

        $test = new FixturizedTestCase('testSkipIfFalse');
        $test->run();
        $result = $test->status();
        $this->assertInstanceOf(Success::class, $result);
    }

    /**
     * test withErrorReporting
     */
    public function testWithErrorReporting(): void
    {
        $errorLevel = error_reporting();
        $this->withErrorReporting(E_USER_WARNING, function (): void {
              $this->assertSame(E_USER_WARNING, error_reporting());
        });
        $this->assertSame($errorLevel, error_reporting());
    }

    /**
     * test withCaptureError
     */
    public function testCaptureError(): void
    {
        $error = $this->captureError(E_USER_WARNING, function (): void {
            trigger_error('Something bad', E_USER_WARNING);
        });
        $this->assertEquals('Something bad', $error->getMessage());
        $this->assertEqualsWithDelta(__LINE__, $error->getLine(), 10);
        $this->assertEquals(E_USER_WARNING, $error->getCode());
        $this->assertEquals(__FILE__, $error->getFile());
    }

    /**
     * test withCaptureError
     */
    public function testCaptureErrorNoError(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->captureError(E_USER_WARNING, function (): void {
            // nothing
        });
    }

    /**
     * test withErrorReporting with exceptions
     */
    public function testWithErrorReportingWithException(): void
    {
        $this->expectException(AssertionFailedError::class);

        $errorLevel = error_reporting();
        try {
            $this->withErrorReporting(E_USER_WARNING, function (): void {
                $this->assertSame(1, 2);
            });
        } finally {
            $this->assertSame($errorLevel, error_reporting());
        }
    }

    /**
     * test deprecated
     */
    public function testDeprecated(): void
    {
        $this->deprecated(function (): void {
            trigger_error('deprecation message', E_USER_DEPRECATED);
        });
    }

    /**
     * Tests forwarding unrelated errors and restoring the previous handler.
     */
    #[WithoutErrorHandler]
    public function testDeprecatedWithPreviousErrorHandler(): void
    {
        $errors = [];
        $handler = function (int $code, string $message) use (&$errors): bool {
            $errors[] = [$code, $message];

            return true;
        };
        set_error_handler($handler);
        try {
            $this->deprecated(function (): void {
                trigger_error('warning message', E_USER_WARNING);
                trigger_error('deprecation message', E_USER_DEPRECATED);
            });

            $this->assertSame([[E_USER_WARNING, 'warning message']], $errors);
            $this->assertSame($handler, get_error_handler());
        } finally {
            restore_error_handler();
        }
    }

    /**
     * test deprecated with assert after trigger warning
     */
    public function testDeprecatedWithAssertAfterTriggerWarning(): void
    {
        $previousHandler = get_error_handler();
        try {
            $this->deprecated(function (): void {
                trigger_error('deprecation message', E_USER_DEPRECATED);
                $this->fail('A random message');
            });

            $this->fail();
        } catch (Exception $e) {
            $this->assertStringContainsString('A random message', $e->getMessage());
        } finally {
            $this->assertSame($previousHandler, get_error_handler());
        }
    }

    /**
     * test deprecated
     */
    public function testDeprecatedWithNoDeprecation(): void
    {
        try {
            $this->deprecated(function (): void {
            });

            $this->fail();
        } catch (Exception $e) {
            $this->assertStringStartsWith('Should have at least one deprecation warning', $e->getMessage());
        }
    }

    /**
     * test deprecated() with duplicate deprecation with same messsage and line
     */
    public function testDeprecatedWithDuplicatedDeprecation(): void
    {
        /**
         * setting stackframe = 0 and having same method
         * to have same deprecation message and same line for all cases
         */
        $fun = function (): void {
            deprecationWarning('5.0.0', 'Test same deprecation message', 0);
        };
        $this->deprecated(function () use ($fun): void {
            $fun();
        });
        $this->deprecated(function () use ($fun): void {
            $fun();
        });
    }

    /**
     * Test that TestCase::setUp() backs up values.
     */
    public function testSetupBackUpValues(): void
    {
        $this->assertArrayHasKey('debug', $this->configure);
    }

    /**
     * test assertTextNotEquals()
     */
    public function testAssertTextNotEquals(): void
    {
        $one = "\r\nOne\rTwooo";
        $two = "\nOne\nTwo";
        $this->assertTextNotEquals($one, $two);
    }

    /**
     * test assertTextEquals()
     */
    public function testAssertTextEquals(): void
    {
        $one = "\r\nOne\rTwo";
        $two = "\nOne\nTwo";
        $this->assertTextEquals($one, $two);
    }

    /**
     * test assertTextStartsWith()
     */
    public function testAssertTextStartsWith(): void
    {
        $stringDirty = "some\nstring\r\nwith\rdifferent\nline endings!";

        $this->assertStringStartsWith("some\nstring", $stringDirty);
        $this->assertStringStartsNotWith("some\r\nstring\r\nwith", $stringDirty);
        $this->assertStringStartsNotWith("some\nstring\nwith", $stringDirty);

        $this->assertTextStartsWith("some\nstring\nwith", $stringDirty);
        $this->assertTextStartsWith("some\r\nstring\r\nwith", $stringDirty);
    }

    /**
     * test assertTextStartsNotWith()
     */
    public function testAssertTextStartsNotWith(): void
    {
        $stringDirty = "some\nstring\r\nwith\rdifferent\nline endings!";

        $this->assertTextStartsNotWith("some\nstring\nwithout", $stringDirty);
    }

    /**
     * test assertTextEndsWith()
     */
    public function testAssertTextEndsWith(): void
    {
        $stringDirty = "some\nstring\r\nwith\rdifferent\nline endings!";

        $this->assertTextEndsWith("string\nwith\r\ndifferent\rline endings!", $stringDirty);
        $this->assertTextEndsWith("string\r\nwith\ndifferent\nline endings!", $stringDirty);
    }

    /**
     * test assertTextEndsNotWith()
     */
    public function testAssertTextEndsNotWith(): void
    {
        $stringDirty = "some\nstring\r\nwith\rdifferent\nline endings!";

        $this->assertStringEndsNotWith("different\nline endings", $stringDirty);
        $this->assertTextEndsNotWith("different\rline endings", $stringDirty);
    }

    /**
     * test assertTextContains()
     */
    public function testAssertTextContains(): void
    {
        $stringDirty = "some\nstring\r\nwith\rdifferent\nline endings!";

        $this->assertStringContainsString('different', $stringDirty);
        $this->assertStringNotContainsString("different\rline", $stringDirty);

        $this->assertTextContains("different\rline", $stringDirty);
    }

    /**
     * test assertTextNotContains()
     */
    public function testAssertTextNotContains(): void
    {
        $stringDirty = "some\nstring\r\nwith\rdifferent\nline endings!";

        $this->assertTextNotContains("different\rlines", $stringDirty);
    }

    /**
     * test testAssertWithinRange()
     */
    public function testAssertWithinRange(): void
    {
        $this->assertWithinRange(21, 22, 1, 'Not within range');
        $this->assertWithinRange(21.3, 22.2, 1.0, 'Not within range');
    }

    /**
     * test testAssertNotWithinRange()
     */
    public function testAssertNotWithinRange(): void
    {
        $this->assertNotWithinRange(21, 23, 1, 'Within range');
        $this->assertNotWithinRange(21.3, 22.2, 0.7, 'Within range');
    }

    /**
     * test getMockForModel()
     */
    public function testGetMockForModel(): void
    {
        $this->skipIf(version_compare(Version::id(), '12.0.0', '>='), 'This test is not compatible with PHPUnit 12');

        static::setAppNamespace();
        // No methods will be mocked if $methods argument of getMockForModel() is empty.
        $Posts = $this->getMockForModel('Posts');
        $entity = new Entity([]);

        $this->assertInstanceOf(PostsTable::class, $Posts);
        $this->assertSame('posts', $Posts->getTable());

        $Posts = $this->getMockForModel('Posts', ['save']);
        $Posts->expects($this->once())
            ->method('save')
            ->willReturn(false);
        $this->assertSame(false, $Posts->save($entity));
        $this->assertSame(Entity::class, $Posts->getEntityClass());
        $this->assertInstanceOf(Connection::class, $Posts->getConnection());
        $this->assertSame('test', $Posts->getConnection()->configName());

        $Tags = $this->getMockForModel('Tags', ['save']);
        $this->assertSame(Tag::class, $Tags->getEntityClass());
    }

    /**
     * Test getMockForModel on secondary datasources.
     */
    public function testGetMockForModelSecondaryDatasource(): void
    {
        ConnectionManager::alias('test', 'secondary');

        $post = $this->getMockForModel(SecondaryPostsTable::class, ['save']);
        $this->assertSame('test', $post->getConnection()->configName());
    }

    /**
     * test getMockForModel() with plugin models
     */
    public function testGetMockForModelWithPlugin(): void
    {
        static::setAppNamespace();
        $this->loadPlugins(['TestPlugin']);
        $TestPluginComment = $this->getMockForModel('TestPlugin.TestPluginComments');

        $result = $this->getTableLocator()->get('TestPlugin.TestPluginComments');
        $this->assertInstanceOf(TestPluginCommentsTable::class, $result);
        $this->assertSame($TestPluginComment, $result);

        $TestPluginComment = $this->getMockForModel('TestPlugin.TestPluginComments', ['save']);

        $this->assertInstanceOf(TestPluginCommentsTable::class, $TestPluginComment);
        $this->assertSame(Entity::class, $TestPluginComment->getEntityClass());
        $TestPluginComment->expects($this->exactly(1))
            ->method('save')
            ->willReturn(false);

        $entity = new Entity([]);
        $this->assertFalse($TestPluginComment->save($entity));

        $TestPluginAuthors = $this->getMockForModel('TestPlugin.Authors', ['save']);
        $this->assertInstanceOf(AuthorsTable::class, $TestPluginAuthors);
        $this->assertSame(Author::class, $TestPluginAuthors->getEntityClass());
        $this->clearPlugins();
    }

    /**
     * testGetMockForModelTable
     */
    public function testGetMockForModelTable(): void
    {
        $Mock = $this->getMockForModel(
            'Table',
            ['save'],
            ['alias' => 'Comments', 'className' => Table::class],
        );

        $result = $this->getTableLocator()->get('Comments');
        $this->assertInstanceOf(Table::class, $result);
        $this->assertSame('Comments', $Mock->getAlias());

        $Mock->expects($this->exactly(1))
            ->method('save')
            ->willReturn(false);

        $entity = new Entity([]);
        $this->assertFalse($Mock->save($entity));

        $allMethodsStubs = $this->getMockForModel(
            'Table',
            [],
            ['alias' => 'Comments', 'className' => Table::class],
        );
        $result = $this->getTableLocator()->get('Comments');
        $this->assertInstanceOf(Table::class, $result);
        $this->assertEmpty([], $allMethodsStubs->getAlias());
    }

    /**
     * Test getting a table mock that doesn't have a preset table name sets the proper name
     */
    public function testGetMockForModelSetTable(): void
    {
        static::setAppNamespace();
        ConnectionManager::alias('test', 'custom_i18n_datasource');

        $I18n = $this->getMockForModel('CustomI18n', ['save']);
        $this->assertSame('custom_i18n_table', $I18n->getTable());

        $Tags = $this->getMockForModel('Tags', ['save']);
        $this->assertSame('tags', $Tags->getTable());
        ConnectionManager::dropAlias('custom_i18n_datasource');
    }

    /**
     * Make sure the mocked objects behaves as a table object as well as a mockery object
     */
    public function testMockModel(): void
    {
        static::setAppNamespace();
        $entity = new Entity([]);

        $Posts = $this->mockModel('Posts');

        $this->assertInstanceOf(PostsTable::class, $Posts);
        $this->assertSame('posts', $Posts->getTable());

        $Posts = $this->mockModel('Posts');
        $Posts->shouldReceive('save')
            ->once()
            ->andReturn(false);
        $this->assertFalse($Posts->save($entity));
        $this->assertSame(Entity::class, $Posts->getEntityClass());
        $this->assertInstanceOf(Connection::class, $Posts->getConnection());
        $this->assertSame('test', $Posts->getConnection()->configName());

        $Tags = $this->mockModel('Tags');
        $this->assertSame(Tag::class, $Tags->getEntityClass());
    }

    /**
     * Test mockModel on secondary datasource.
     */
    public function testMockModelSecondaryDatasource(): void
    {
        ConnectionManager::alias('test', 'secondary');

        $post = $this->mockModel(SecondaryPostsTable::class);
        $this->assertSame('test', $post->getConnection()->configName());
    }

    /**
     * test mockModel() with plugin models
     */
    public function testMockModelWithPlugin(): void
    {
        static::setAppNamespace();
        $this->loadPlugins(['TestPlugin']);
        $TestPluginComment = $this->mockModel('TestPlugin.TestPluginComments');

        $result = $this->getTableLocator()->get('TestPlugin.TestPluginComments');
        $this->assertInstanceOf(TestPluginCommentsTable::class, $result);
        $this->assertSame($TestPluginComment, $result);

        $TestPluginComment = $this->mockModel('TestPlugin.TestPluginComments');

        $this->assertInstanceOf(TestPluginCommentsTable::class, $TestPluginComment);
        $this->assertSame(Entity::class, $TestPluginComment->getEntityClass());
        $TestPluginComment->shouldReceive('save')
            ->once()
            ->andReturn(false);

        $entity = new Entity([]);
        $this->assertFalse($TestPluginComment->save($entity));

        $TestPluginAuthors = $this->mockModel('TestPlugin.Authors');
        $this->assertInstanceOf(AuthorsTable::class, $TestPluginAuthors);
        $this->assertSame(Author::class, $TestPluginAuthors->getEntityClass());
        $this->clearPlugins();
    }

    /**
     * Make sure the mock behaves correctly as a table object
     */
    public function testMockModelTable(): void
    {
        $Mock = $this->mockModel(
            'Table',
            ['alias' => 'Comments', 'className' => Table::class],
        );

        $result = $this->getTableLocator()->get('Comments');
        $this->assertInstanceOf(Table::class, $result);
        $this->assertSame('Comments', $Mock->getAlias());

        $Mock->shouldReceive('save')
            ->once()
            ->andReturn(false);

        $entity = new Entity([]);
        $this->assertFalse($Mock->save($entity));

        $allMethodsStubs = $this->mockModel(
            'Table',
            ['alias' => 'Comments', 'className' => Table::class],
        );
        $result = $this->getTableLocator()->get('Comments');
        $this->assertInstanceOf(Table::class, $result);
        $this->assertSame('Comments', $allMethodsStubs->getAlias());
    }

    /**
     * Test getting a table mockery model that doesn't have a preset table name sets the proper name
     */
    public function testMockModelSetTable(): void
    {
        static::setAppNamespace();
        ConnectionManager::alias('test', 'custom_i18n_datasource');

        $I18n = $this->mockModel('CustomI18n');
        $this->assertSame('custom_i18n_table', $I18n->getTable());

        $Tags = $this->mockModel('Tags');
        $this->assertSame('tags', $Tags->getTable());
        ConnectionManager::dropAlias('custom_i18n_datasource');
    }

    /**
     * Test loadRoutes() helper
     */
    public function testLoadRoutes(): void
    {
        $url = ['controller' => 'Articles', 'action' => 'index'];
        try {
            Router::url($url);
            $this->fail('Missing URL should throw an exception');
        } catch (MissingRouteException) {
        }
        Configure::write('App.namespace', 'TestApp');
        $this->loadRoutes();

        $result = Router::url($url);
        $this->assertSame('/app/articles', $result);
    }
}
