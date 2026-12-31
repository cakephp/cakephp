<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\Runtime;

use Cake\Container\ContainerInterface;
use Cake\Container\ResetInterface;
use Cake\Container\ScopedContainerInterface;
use Cake\Controller\ComponentRegistry;
use Cake\Controller\Controller;
use Cake\Controller\ControllerFactory;
use Cake\Core\BasePlugin;
use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Event\EventList;
use Cake\Event\EventListenerInterface;
use Cake\Event\EventManager;
use Cake\Http\BaseApplication;
use Cake\Http\MiddlewareQueue;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Http\ServerRequestFactory;
use Cake\Http\Session;
use Cake\I18n\I18n;
use Cake\ORM\Locator\LocatorInterface;
use Cake\ORM\Locator\TableContainer;
use Cake\ORM\Locator\TableLocator;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Routing\Middleware\RoutingMiddleware;
use Cake\Routing\RouteBuilder;
use Cake\Routing\Router;
use Cake\Runtime\HttpWorker;
use Cake\TestSuite\TestCase;
use LogicException;
use Mockery;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use stdClass;
use TestApp\Http\MiddlewareApplication;
use WeakReference;

class HttpWorkerTest extends TestCase
{
    protected function application(): MiddlewareApplication
    {
        return new class ('', new EventManager()) extends MiddlewareApplication {
            public function bootstrap(): void
            {
            }
        };
    }

    public function testWorkerHasOnlyScopedDispatch(): void
    {
        $worker = new HttpWorker($this->application());
        $this->assertIsNotCallable([$worker, 'run']);
        $this->assertIsNotCallable([$worker, 'emit']);
    }

    public function testRejectOuterTransaction(): void
    {
        $worker = new HttpWorker($this->application());
        $connection = ConnectionManager::get('test');
        $connection->begin();
        try {
            $this->expectException(LogicException::class);
            $worker->serve(new ServerRequest(), static function (): void {
            });
        } finally {
            $this->assertTrue($connection->inTransaction());
            $connection->rollback(true);
        }
    }

    public function testRejectUnsupportedLocators(): void
    {
        $original = TableRegistry::getTableLocator();
        $tables = new TableLocator();
        $tables->set('Posts', new Table(['alias' => 'Posts']));
        try {
            foreach ([$tables, Mockery::mock(LocatorInterface::class)] as $locator) {
                TableRegistry::setTableLocator($locator);
                try {
                    $worker = new HttpWorker($this->application());
                    $worker->serve(new ServerRequest(), static function (): void {
                    });
                    $this->fail('Expected unsafe table locator to be rejected');
                } catch (LogicException $exception) {
                    $this->assertStringContainsString('locator', $exception->getMessage());
                }
            }
        } finally {
            TableRegistry::setTableLocator($original);
        }
    }

    public function testWorkerBindingsAndDelegates(): void
    {
        $app = $this->application();
        $container = $app->getContainer();
        $binding = $container->addShared(ContainerInterface::class, $container);
        $definition = $container->addShared(ComponentRegistry::class);
        $delegate = new TableContainer();
        $container->delegate($delegate);
        $worker = new HttpWorker($app);
        for ($i = 0; $i < 2; $i++) {
            $worker->serve(new ServerRequest(), function () use ($delegate, $container): void {
                $container->add(ContainerInterface::class, $container);
                $this->assertSame(TableRegistry::getTableLocator(), $delegate->getTableLocator());
            });
            $this->assertSame($binding, $container->extend(ContainerInterface::class));
            $this->assertSame($definition, $container->extend(ComponentRegistry::class));
            $this->assertFalse($container->hasDefinition(ServerRequest::class));
        }
    }

    public function testBootstrapRoutesAreIndependent(): void
    {
        $app = $this->application();
        $plugin = new BasePlugin(['name' => 'Example']);
        $app->addPlugin($plugin);
        Router::createRouteBuilder()->connect('/test', ['controller' => 'Tests'], ['_name' => 'test']);
        $worker = new HttpWorker($app);
        $worker->serve(new ServerRequest(), static function () use ($plugin): void {
            Router::routes()[0]->setMethods(['POST']);
            $plugin->disable('routes');
        });
        $worker->serve(new ServerRequest(), function () use ($plugin): void {
            $this->assertTrue($plugin->isEnabled('routes'));
            $this->assertArrayNotHasKey('_method', Router::routes()[0]->defaults);
        });
    }

    public function testCloseReplacedAndReopenedSessions(): void
    {
        $app = new class ('') extends MiddlewareApplication {
            public Session $replacement;

            public Session $intermediate;

            public function bootstrap(): void
            {
            }

            public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
            {
                return $middlewareQueue->add(function ($request, $handler) {
                    $this->intermediate->start();

                    return $handler->handle($request->withAttribute('session', $this->intermediate));
                })->add(function ($request, $handler) {
                    $this->replacement->start();

                    return $handler->handle($request->withAttribute('session', $this->replacement));
                });
            }
        };
        $app->intermediate = new Session();
        $app->replacement = new Session();
        $worker = new HttpWorker($app);
        $worker->serve(new ServerRequest(), function () use ($app): void {
            $this->assertFalse($app->intermediate->started());
            $this->assertFalse($app->replacement->started());
            $app->replacement->start();
        });
        $this->assertFalse($app->replacement->started());
    }

    public function testRequestConnectionsCanBeReconfigured(): void
    {
        $worker = new HttpWorker($this->application());
        try {
            for ($i = 0; $i < 2; $i++) {
                $worker->serve(new ServerRequest(), function (): void {
                    $connection = Mockery::mock(Connection::class);
                    $connection->allows('inTransaction')->andReturn(false);
                    ConnectionManager::setConfig('tenant', $connection);
                    $this->assertSame($connection, ConnectionManager::get('tenant'));
                });
            }
        } finally {
            ConnectionManager::drop('tenant');
        }
    }

    public function testRequestConnectionCleanupContinuesAfterRollbackFailure(): void
    {
        $worker = new HttpWorker($this->application());
        $first = Mockery::mock(Connection::class);
        $second = Mockery::mock(Connection::class);
        $first->allows('inTransaction')->andReturn(true);
        $second->allows('inTransaction')->andReturn(true);
        $first->expects('rollback')->with(true)->andThrow(new RuntimeException('rollback failed'));
        $second->expects('rollback')->with(true)->andReturn(true);
        try {
            $worker->serve(new ServerRequest(), static function () use ($first, $second): void {
                ConnectionManager::setConfig('tenant', $first);
                ConnectionManager::setConfig('otherTenant', $second);
                ConnectionManager::get('tenant');
                ConnectionManager::get('otherTenant');
            });
            $this->fail('Expected rollback failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('rollback failed', $exception->getMessage());
            $this->assertNull(ConnectionManager::getConfig('tenant'));
            $this->assertNull(ConnectionManager::getConfig('otherTenant'));
        } finally {
            ConnectionManager::drop('tenant');
            ConnectionManager::drop('otherTenant');
        }
    }

    public function testEarlyResponseUsesForwardedRequest(): void
    {
        $app = new class ('') extends MiddlewareApplication {
            public ServerRequest $resolved;

            public function bootstrap(): void
            {
            }

            public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
            {
                return $middlewareQueue
                    ->add(static fn($request, $handler) => $handler->handle($request->withAttribute('identity', 42)))
                    ->add(function (): Response {
                        $this->resolved = $this->getContainer()->get(ServerRequest::class);

                        return new Response();
                    });
            }
        };
        $worker = new HttpWorker($app);
        $worker->serve(new ServerRequest(), function () use ($app): void {
            $this->assertSame(42, $app->resolved->getAttribute('identity'));
            $this->assertSame(Router::getRequest(), $app->resolved);
        });
    }

    public function testRouteMiddlewareUsesForwardedRequest(): void
    {
        $app = new class ('') extends MiddlewareApplication {
            public ServerRequest $resolved;

            public function bootstrap(): void
            {
            }

            public function routes(RouteBuilder $routes): void
            {
                $routes->registerMiddleware(
                    'identity',
                    static fn($request, $handler) => $handler->handle($request->withAttribute('identity', 42)),
                );
                $routes->registerMiddleware('early', function (): Response {
                    $this->resolved = $this->getContainer()->get(ServerRequest::class);

                    return new Response();
                });
                $routes->applyMiddleware('identity', 'early');
                $routes->connect('/test', ['controller' => 'Tests', 'action' => 'index']);
            }

            public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
            {
                return $middlewareQueue->add(new RoutingMiddleware($this));
            }
        };
        $worker = new HttpWorker($app);
        $worker->serve(new ServerRequest(['url' => '/test']), function () use ($app): void {
            $this->assertSame(42, $app->resolved->getAttribute('identity'));
            $this->assertSame(Router::getRequest(), $app->resolved);
        });
    }

    public function testControllerMiddlewareUsesForwardedRequest(): void
    {
        $app = new class ('') extends BaseApplication {
            public function bootstrap(): void
            {
            }

            public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
            {
                return $middlewareQueue;
            }

            public function setControllerFactory(ControllerFactory $factory): void
            {
                $this->controllerFactory = $factory;
            }
        };
        $container = $app->getContainer();
        $resolved = null;
        $controller = new Controller(new ServerRequest());
        $controller->middleware(
            static fn($request, $handler) => $handler->handle($request->withAttribute('identity', 42)),
        );
        $controller->middleware(static function () use ($container, &$resolved): Response {
            $resolved = $container->get(ServerRequest::class);

            return new Response();
        });
        $factory = Mockery::mock(ControllerFactory::class, [$container])->makePartial();
        $factory->allows('create')->andReturn($controller);
        $app->setControllerFactory($factory);

        $worker = new HttpWorker($app);
        $worker->serve(new ServerRequest(), static function (): void {
        });
        $this->assertInstanceOf(ServerRequest::class, $resolved);
        $this->assertSame(42, $resolved->getAttribute('identity'));
    }

    public function testConnectionAliasesAreRestoredAfterFailure(): void
    {
        $app = new class ('') extends MiddlewareApplication {
            public function bootstrap(): void
            {
            }
        };
        $worker = new HttpWorker($app);
        $aliases = ConnectionManager::aliases();
        try {
            $worker->serve(new ServerRequest(), static function (): void {
                ConnectionManager::alias('tenant', 'default');
                ConnectionManager::alias('tenant', 'temporary');
                throw new RuntimeException('send');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('send', $exception->getMessage());
        }
        try {
            $worker->serve(new ServerRequest(), function () use ($aliases): void {
                $this->assertSame($aliases, ConnectionManager::aliases());
            });
        } finally {
            ConnectionManager::dropAlias('temporary');
            ConnectionManager::dropAlias('default');
            foreach ($aliases as $alias => $source) {
                ConnectionManager::alias($source, $alias);
            }
        }
    }

    public function testRequestEventTrackingReleasesRequests(): void
    {
        $events = new EventManager();
        $events->setEventList(new EventList());
        $app = new class ('', $events) extends MiddlewareApplication {
            public function bootstrap(): void
            {
            }
        };
        $worker = new HttpWorker($app);
        $request = new ServerRequest();
        $reference = WeakReference::create($request);
        $worker->serve($request, function () use ($app): void {
            $manager = $app->getEventManager();
            $this->assertInstanceOf(EventManager::class, $manager);
            $this->assertTrue($manager->isTrackingEvents());
            $this->assertTrue($manager->getEventList()->hasEvent('Server.buildMiddleware'));
        });
        unset($request);
        gc_collect_cycles();
        $this->assertNull($reference->get());
        $this->assertTrue($events->getEventList()->hasEvent('Application.buildContainer'));
        $this->assertFalse($events->getEventList()->hasEvent('Server.terminate'));
    }

    public function testScopedListenerResolvedForEachRequest(): void
    {
        $listener = new class implements EventListenerInterface {
            public int $calls = 0;

            public function implementedEvents(): array
            {
                return ['Server.terminate' => 'terminate'];
            }

            public function terminate(): void
            {
                $this->calls++;
            }
        };
        $app = new class ('', new EventManager()) extends MiddlewareApplication {
            public string $listener;

            public function eventListeners(): array
            {
                return [$this->listener];
            }

            public function bootstrap(): void
            {
                $this->registerEvents();
                $this->getEventManager()->on('Server.terminate', static function ($event): void {
                    $event->stopPropagation();
                });
                $this->getEventManager()->dispatch('Server.terminate');
            }
        };
        $app->listener = $listener::class;
        $container = $app->getContainer();
        $this->assertInstanceOf(ScopedContainerInterface::class, $container);
        $container->addScoped($listener::class);
        $container->addShared('dispatchOnReset', new class ($app) implements ResetInterface {
            public function __construct(private BaseApplication $app)
            {
            }

            public function reset(): void
            {
                $this->app->getEventManager()->dispatch('Server.terminate');
            }
        });
        $container->get('dispatchOnReset');
        $bootstrap = $container->get($listener::class);
        $worker = new HttpWorker($app);
        $this->assertSame(2, $bootstrap->calls);
        for ($i = 0; $i < 3; $i++) {
            $worker->serve(new ServerRequest(), static function () use ($container, &$current, $listener): void {
                $current = $container->get($listener::class);
            });
            $this->assertSame(2, $current->calls);
        }
        foreach ([true, false] as $subscriber) {
            $worker->serve(new ServerRequest(), static function () use ($app, $container, &$current, $listener, $subscriber): void {
                $current = $container->get($listener::class);
                if ($subscriber) {
                    $app->getEventManager()->off($current);
                } else {
                    $app->getEventManager()->off('Server.terminate', $current->terminate(...));
                }
            });
            $this->assertSame(0, $current->calls);
        }
    }

    public function testSequentialRequests(): void
    {
        Configure::delete('App.fullBaseUrl');
        Router::reload();
        $locale = I18n::getLocale();
        $app = new class ('', new EventManager()) extends BaseApplication {
            public int $boots = 0;
            public int $pluginsBooted = 0;

            public function bootstrap(): void
            {
                $this->boots++;
                Configure::write('Worker.value', 'original');
                $container = $this->getContainer();
                if (!$container instanceof ScopedContainerInterface) {
                    throw new RuntimeException('Missing scoped container');
                }
                $container->addScoped(stdClass::class);
            }

            public function pluginBootstrap(): void
            {
                $this->pluginsBooted++;
            }

            public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
            {
                return $middlewareQueue->add(static function (ServerRequest $request): Response {
                    $response = new Response()->withHeader('X-Base', Router::fullBaseUrl())
                        ->withHeader('X-Setting', Configure::read('Worker.value'))
                        ->withHeader('X-Locale', I18n::getLocale());
                    Configure::write('Worker.value', 'modified');
                    I18n::setLocale('de_AT');
                    Router::createRouteBuilder()->connect('/test', ['controller' => 'Tests']);

                    return $response;
                });
            }
        };
        $worker = new HttpWorker($app);
        $requests = [];
        $services = [];
        $app->getEventManager()->on('Server.terminate', static function ($event, $request) use (&$requests, &$services, $app): void {
            $requests[] = $request;
            $services[] = $app->getContainer()->get(stdClass::class);
        });
        foreach (['https://a.example.com', 'http://b.example.org:8080'] as $index => $base) {
            $request = new ServerRequestFactory()->createServerRequest('GET', $base . '/test');
            $worker->serve($request, function (ResponseInterface $response) use ($base, $locale, $app, $request): void {
                $this->assertSame($base, $response->getHeaderLine('X-Base'));
                $this->assertSame('original', $response->getHeaderLine('X-Setting'));
                $this->assertSame($locale, $response->getHeaderLine('X-Locale'));
                $this->assertSame($request, $app->getContainer()->get(ServerRequest::class));
                $this->assertCount(1, Router::routes());
            });
            $this->assertSame($request, $requests[$index]);
            $this->assertNull(Router::getRequest());
            $this->assertNull(Configure::read('App.fullBaseUrl'));
            $this->assertSame($locale, I18n::getLocale());
        }
        $this->assertNotSame($services[0], $services[1]);
        $this->assertSame(1, $app->boots);
        $this->assertSame(1, $app->pluginsBooted);
    }

    public function testRollbackLeakedTransaction(): void
    {
        $app = new class ('') extends BaseApplication {
            public function bootstrap(): void
            {
            }

            public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
            {
                return $middlewareQueue->add(static function (): Response {
                    $connection = ConnectionManager::get('test');
                    $connection->begin();
                    $connection->begin();

                    return new Response();
                });
            }
        };
        $connection = ConnectionManager::get('test');
        $this->assertInstanceOf(Connection::class, $connection);
        $worker = new HttpWorker($app);
        try {
            $worker->serve(new ServerRequest(), static function (): void {
            });
            $this->assertFalse($connection->inTransaction());
        } finally {
            $connection->rollback(true);
        }
    }

    public function testRollbackDroppedConnection(): void
    {
        $connection = ConnectionManager::get('test');
        $this->assertInstanceOf(Connection::class, $connection);
        $worker = new HttpWorker($this->application());
        try {
            $worker->serve(new ServerRequest(), static function () use ($connection): void {
                $connection->begin();
                ConnectionManager::drop('test');
            });
            $this->assertFalse($connection->inTransaction());
            $this->assertSame($connection, ConnectionManager::get('test'));
            $worker->serve(new ServerRequest(), static function (): void {
            });
        } finally {
            $connection->rollback(true);
        }
    }

    public function testFailuresStillReleaseRequestState(): void
    {
        $app = new class ('') extends BaseApplication {
            public function bootstrap(): void
            {
            }

            public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
            {
                return $middlewareQueue->add(static function (ServerRequest $request): Response {
                    Configure::write('Worker.failed', true);
                    if ($request->hasHeader('X-Fail')) {
                        throw new RuntimeException('middleware');
                    }

                    return new Response();
                });
            }
        };
        $worker = new HttpWorker($app);
        foreach (['middleware', 'emitter'] as $failure) {
            $session = Mockery::mock(Session::class);
            $session->expects('close')->once();
            $session->allows('started')->andReturn(false);
            $request = new ServerRequest(['session' => $session]);
            if ($failure === 'middleware') {
                $request = $request->withHeader('X-Fail', '1');
            }
            try {
                $worker->serve($request, static function (): void {
                    throw new RuntimeException('emitter');
                });
                $this->fail('Expected exception');
            } catch (RuntimeException $exception) {
                $this->assertSame($failure, $exception->getMessage());
            }
            $this->assertNull(Router::getRequest());
            $this->assertNull(Configure::read('Worker.failed'));
        }
    }
}
