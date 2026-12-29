<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\Runtime;

use Cake\Container\ScopedContainerInterface;
use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Event\EventManager;
use Cake\Http\BaseApplication;
use Cake\Http\MiddlewareQueue;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Http\ServerRequestFactory;
use Cake\Http\Session;
use Cake\I18n\I18n;
use Cake\Routing\Router;
use Cake\Runtime\HttpWorker;
use Cake\TestSuite\TestCase;
use Mockery;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use stdClass;

class HttpWorkerTest extends TestCase
{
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
