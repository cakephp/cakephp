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
 * @since         3.3.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Http;

use Cake\Core\Configure;
use Cake\Core\HttpApplicationInterface;
use Cake\Core\RequestScopeInterface;
use Cake\Event\EventInterface;
use Cake\Event\EventManager;
use Cake\Event\EventManagerInterface;
use Cake\Http\BaseApplication;
use Cake\Http\CallbackStream;
use Cake\Http\Client\Response as ClientResponse;
use Cake\Http\MiddlewareQueue;
use Cake\Http\Response;
use Cake\Http\ResponseEmitter;
use Cake\Http\Server;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use LogicException;
use Mockery;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use TestApp\Http\MiddlewareApplication;

require_once __DIR__ . '/server_mocks.php';

/**
 * Server test case
 */
class ServerTest extends TestCase
{
    /**
     * @var string
     */
    protected $config;

    /**
     * @var array
     */
    protected $server;

    /**
     * @var \Cake\Http\MiddlewareQueue
     */
    protected $middlewareQueue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->server = $_SERVER;
        $this->config = dirname(__DIR__, 2) . '/test_app/config';
        $GLOBALS['mockedHeaders'] = [];
        $GLOBALS['mockedHeadersSent'] = true;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $_SERVER = $this->server;
        unset($GLOBALS['mockedHeadersSent']);
    }

    /**
     * test get/set on the app
     */
    public function testAppGetSet(): void
    {
        $eventManager = new EventManager();
        $app = new class ($this->config, $eventManager) extends BaseApplication
        {
            public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
            {
                return $middlewareQueue;
            }
        };

        $server = new Server($app);
        $this->assertSame($app, $server->getApp());
        $this->assertSame($app->getEventManager(), $server->getEventManager());
    }

    /**
     * test run building a response
     */
    public function testRunWithRequest(): void
    {
        $request = new ServerRequest();
        $request = $request->withHeader('X-pass', 'request header');

        $app = new MiddlewareApplication($this->config);
        $server = new Server($app);
        $res = $server->run($request);
        $this->assertSame(
            'source header',
            $res->getHeaderLine('X-testing'),
            'Input response is carried through out middleware',
        );
        $this->assertSame(
            'request header',
            $res->getHeaderLine('X-pass'),
            'Request is used in middleware',
        );
    }

    public function testRunCallingPluginHooks(): void
    {
        $request = new ServerRequest();
        $request = $request->withHeader('X-pass', 'request header');

        /** @var \TestApp\Http\MiddlewareApplication|\Mockery\MockInterface $app */
        $app = Mockery::spy(MiddlewareApplication::class, [$this->config])
            ->makePartial();

        $server = new Server($app);
        $res = $server->run($request);
        $this->assertSame(
            'source header',
            $res->getHeaderLine('X-testing'),
            'Input response is carried through out middleware',
        );
        $this->assertSame(
            'request header',
            $res->getHeaderLine('X-pass'),
            'Request is used in middleware',
        );

        $app->shouldHaveReceived('pluginBootstrap')
            ->once();
        $app->shouldHaveReceived('pluginMiddleware')
            ->with(Mockery::type(MiddlewareQueue::class))
            ->once();
    }

    /**
     * test run building a request from globals.
     */
    public function testRunWithGlobals(): void
    {
        $_SERVER['HTTP_X_PASS'] = 'globalvalue';

        $app = new MiddlewareApplication($this->config);
        $server = new Server($app);

        $res = $server->run();
        $this->assertSame(
            'globalvalue',
            $res->getHeaderLine('X-pass'),
            'Default request is made from server',
        );
    }

    /**
     * Test middleware being invoked.
     */
    public function testRunMultipleMiddlewareSuccess(): void
    {
        $app = new MiddlewareApplication($this->config);
        $server = new Server($app);
        $res = $server->run();
        $this->assertSame('first', $res->getHeaderLine('X-First'));
        $this->assertSame('second', $res->getHeaderLine('X-Second'));
    }

    /**
     * Test that run closes session after invoking the application (if CakePHP ServerRequest is used).
     */
    public function testRunClosesSessionIfServerRequestUsed(): void
    {
        $sessionMock = Mockery::mock(Session::class);
        $sessionMock->shouldReceive('close')
            ->once();

        $app = new MiddlewareApplication($this->config);
        $server = new Server($app);
        $request = new ServerRequest(['session' => $sessionMock]);
        $res = $server->run($request);

        // assert that app was executed correctly
        $this->assertSame(
            200,
            $res->getStatusCode(),
            'Application was expected to be executed',
        );
        $this->assertSame(
            'source header',
            $res->getHeaderLine('X-testing'),
            'Application was expected to be executed',
        );
    }

    /**
     * Test that run does not close the session if CakePHP ServerRequest is not used.
     */
    public function testRunDoesNotCloseSessionIfServerRequestNotUsed(): void
    {
        $request = Mockery::mock(ServerRequestInterface::class);
        $request->shouldReceive('hasHeader')->andReturn(false);

        $app = new MiddlewareApplication($this->config);
        $server = new Server($app);
        $res = $server->run($request);

        // assert that app was executed correctly
        $this->assertSame(
            200,
            $res->getStatusCode(),
            'Application was expected to be executed',
        );
        $this->assertSame(
            'source header',
            $res->getHeaderLine('X-testing'),
            'Application was expected to be executed',
        );
    }

    /**
     * Test that emit invokes the appropriate methods on the emitter.
     */
    public function testEmit(): void
    {
        $app = new MiddlewareApplication($this->config);
        $server = new Server($app);
        $response = $server->run();
        $final = $response
            ->withHeader('X-First', 'first')
            ->withHeader('X-Second', 'second');

        $emitter = Mockery::mock(ResponseEmitter::class);
        $emitter->shouldReceive('emit')
            ->once()
            ->with($final);

        $server->emit($final, $emitter);
    }

    /**
     * Test that emit invokes the appropriate methods on the emitter.
     */
    public function testEmitCallbackStream(): void
    {
        $GLOBALS['mockedHeadersSent'] = false;
        $response = new ClientResponse(['HTTP/1.1 200 OK', 'x-testing: source header']);
        $response = $response->withBody(new CallbackStream(function (): void {
            echo 'body content';
        }));

        $app = new MiddlewareApplication($this->config);
        $server = new Server($app);
        ob_start();
        $server->emit($response);
        $result = ob_get_clean();
        $this->assertSame('body content', $result);
    }

    /**
     * Ensure that the Server.buildMiddleware event is fired.
     */
    public function testBuildMiddlewareEvent(): void
    {
        $app = new MiddlewareApplication($this->config);
        $server = new Server($app);
        $called = false;

        $server->getEventManager()->on('Server.buildMiddleware', function (EventInterface $event, MiddlewareQueue $middlewareQueue) use (&$called): void {
            $middlewareQueue->add(function ($request, $handler) use (&$called) {
                $called = true;

                return $handler->handle($request);
            });
            $this->middlewareQueue = $middlewareQueue;
        });
        $server->run();
        $this->assertTrue($called, 'Middleware added in the event was not triggered.');
        $this->middlewareQueue->seek(3);
        $this->assertInstanceOf('Closure', $this->middlewareQueue->current()->getCallable(), '2nd last middleware is a closure');
    }

    /**
     * test event manager proxies to the application.
     */
    public function testEventManagerProxies(): void
    {
        $app = new class ($this->config) extends BaseApplication
        {
            public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
            {
                return $middlewareQueue;
            }
        };

        $server = new Server($app);
        $this->assertSame($app->getEventManager(), $server->getEventManager());
    }

    /**
     * test event manager cannot be set on applications without events.
     */
    public function testGetEventManagerNonEventedApplication(): void
    {
        $app = new class implements HttpApplicationInterface {
            public function bootstrap(): void
            {
            }

            public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
            {
                return $middlewareQueue;
            }

            public function handle(ServerRequestInterface $request): Response
            {
                return new Response();
            }
        };

        $server = new Server($app);
        $this->assertSame(EventManager::instance(), $server->getEventManager());
    }

    /**
     * test event manager cannot be set on applications without events.
     */
    public function testSetEventManagerNonEventedApplication(): void
    {
        $app = new class implements HttpApplicationInterface {
            public function bootstrap(): void
            {
            }

            public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
            {
                return $middlewareQueue;
            }

            public function handle(ServerRequestInterface $request): Response
            {
                return new Response();
            }
        };

        $events = new EventManager();
        $server = new Server($app);

        $this->expectException(InvalidArgumentException::class);

        $server->setEventManager($events);
    }

    /**
     * Test server run works without an application implementing ContainerApplicationInterface
     */
    public function testAppWithoutContainerApplicationInterface(): void
    {
        $app = new class implements HttpApplicationInterface {
            public function bootstrap(): void
            {
            }

            public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
            {
                return $middlewareQueue;
            }

            public function handle(ServerRequestInterface $request): Response
            {
                return new Response();
            }
        };
        $server = new Server($app);

        $request = new ServerRequest();
        $this->assertInstanceOf(ResponseInterface::class, $server->run($request));
    }

    public function testTerminateEvent(): void
    {
        $request = new ServerRequest();
        $app = new MiddlewareApplication($this->config);
        $app->getContainer()->add(ServerRequest::class, $request);
        $server = new Server($app);

        $triggered = false;
        $server->getEventManager()->on(
            'Server.terminate',
            function ($event, $request, $response) use (&$triggered): void {
                $triggered = true;
                $this->assertInstanceOf(ServerRequest::class, $request);
                $this->assertInstanceOf(Response::class, $response);
            },
        );

        $emitter = new class extends ResponseEmitter {
            public function emit(ResponseInterface $response, $stream = null): void
            {
            }
        };
        $server->emit(new Response(), $emitter);

        $this->assertTrue($triggered);
    }

    public function testRequestScopeEndsAfterTerminate(): void
    {
        $calls = [];
        $app = new MiddlewareApplication($this->config);
        $server = new Server($app);
        $server->getEventManager()->on(
            'Server.buildRequestScope',
            function (EventInterface $event, RequestScopeInterface $scope) use (&$calls): void {
                $scope->defer(function () use (&$calls): void {
                    $calls[] = 'event';
                });
            },
        );
        $server->getEventManager()->on('Server.terminate', function () use (&$calls): void {
            $calls[] = 'terminate';
        });
        $middleware = new MiddlewareQueue([
            function ($request, $handler) use ($app, &$calls) {
                $app->getContainer()->get(RequestScopeInterface::class)->defer(function () use (&$calls): void {
                    $calls[] = 'middleware';
                });

                return $handler->handle($request);
            },
        ]);

        $emitter = Mockery::mock(ResponseEmitter::class);
        $emitter->expects('emit')->andReturn(true);

        $response = $server->run(new ServerRequest(), $middleware);
        $this->assertSame([], $calls, 'The scope is open until the response has been emitted.');
        $server->emit($response, $emitter);
        $this->assertSame(['terminate', 'middleware', 'event'], $calls);
    }

    public function testRequestScopeEndsWhenEmitFails(): void
    {
        $closed = 0;
        $server = new Server(new MiddlewareApplication($this->config));
        $server->getEventManager()->on(
            'Server.buildRequestScope',
            function (EventInterface $event, RequestScopeInterface $scope) use (&$closed): void {
                $scope->defer(function () use (&$closed): void {
                    $closed++;
                });
            },
        );
        $emitter = Mockery::mock(ResponseEmitter::class);
        $emitter->expects('emit')->andThrow(new RuntimeException('emit'));

        $response = $server->run(new ServerRequest());
        try {
            $server->emit($response, $emitter);
            $this->fail('Expected the emitter failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('emit', $exception->getMessage());
        }
        $this->assertSame(1, $closed);
    }

    public function testRequestScopeEndsWhenRunFails(): void
    {
        $server = new Server(new MiddlewareApplication($this->config));
        $server->getEventManager()->on(
            'Server.buildRequestScope',
            function (EventInterface $event, RequestScopeInterface $scope): void {
                $scope->defer(fn(): never => throw new LogicException('cleanup'));
            },
        );
        $middleware = new MiddlewareQueue([fn(): never => throw new RuntimeException('middleware')]);

        try {
            $server->run(new ServerRequest(), $middleware);
            $this->fail('Expected the cleanup failure.');
        } catch (LogicException $exception) {
            $this->assertSame('cleanup', $exception->getMessage());
            $this->assertSame('middleware', $exception->getPrevious()?->getMessage());
        }
    }

    public function testRunEndsPreviousRequestScope(): void
    {
        $scopes = [];
        $closed = [];
        $server = new Server(new MiddlewareApplication($this->config));
        $server->getEventManager()->on(
            'Server.buildRequestScope',
            function (EventInterface $event, RequestScopeInterface $scope) use (&$scopes, &$closed): void {
                $id = count($scopes);
                $scopes[] = $scope;
                $scope->defer(function () use ($id, &$closed): void {
                    $closed[] = $id;
                });
            },
        );

        $server->run(new ServerRequest());
        $server->run(new ServerRequest());
        $this->assertNotSame($scopes[0], $scopes[1]);
        $this->assertSame([0], $closed);
    }

    /**
     * A worker bootstraps once, so listeners from `events()` and their cleanup must not pile up.
     */
    public function testConsecutiveRequestsInWorker(): void
    {
        $app = new class ($this->config) extends MiddlewareApplication {
            public int $bootstrapped = 0;

            public int $closed = 0;

            public function bootstrap(): void
            {
                $this->bootstrapped++;
                parent::bootstrap();
            }

            public function events(EventManagerInterface $eventManager): EventManagerInterface
            {
                return $eventManager->on(
                    'Server.buildRequestScope',
                    function (EventInterface $event, RequestScopeInterface $scope): void {
                        $scope->defer(Configure::requestResetter());
                        $scope->defer(function (): void {
                            $this->closed++;
                        });
                    },
                );
            }
        };
        $server = new class ($app) extends Server {
            protected bool $bootstrapped = false;

            protected function bootstrap(): void
            {
                if (!$this->bootstrapped) {
                    parent::bootstrap();
                    $this->bootstrapped = true;
                }
            }
        };
        $seen = [];
        $middleware = function (ServerRequestInterface $request, $handler) use (&$seen): ResponseInterface {
            $seen[] = Configure::read('ServerTest.leak');
            Configure::write('ServerTest.leak', $request->getUri()->getPath());
            if ($request->getUri()->getPath() === '/fail') {
                throw new RuntimeException('middleware');
            }

            return $handler->handle($request);
        };
        $emitter = Mockery::mock(ResponseEmitter::class);
        $emitter->expects('emit')->twice()->andReturn(true);

        try {
            $server->run(new ServerRequest(['url' => '/fail']), new MiddlewareQueue([$middleware]));
            $this->fail('Expected the middleware failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('middleware', $exception->getMessage());
        }
        $this->assertSame(1, $app->closed);

        foreach ([2, 3] as $closed) {
            $response = $server->run(new ServerRequest(['url' => '/ok']), new MiddlewareQueue([$middleware]));
            $server->emit($response, $emitter);
            $this->assertSame($closed, $app->closed, 'Cleanup runs once per request.');
        }
        $this->assertSame([null, null, null], $seen);
        $this->assertNull(Configure::read('ServerTest.leak'));
        $this->assertSame(1, $app->bootstrapped);
    }
}
