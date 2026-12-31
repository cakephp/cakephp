<?php
declare(strict_types=1);

namespace Cake\Runtime;

use Cake\Container\ContainerInterface;
use Cake\Container\ScopedContainerInterface;
use Cake\Controller\ComponentRegistry;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\FactoryLocator;
use Cake\Event\EventList;
use Cake\Event\EventManager;
use Cake\Http\BaseApplication;
use Cake\Http\ResponseEmitter;
use Cake\Http\Server;
use Cake\Http\ServerRequest;
use Cake\Http\ServerRequestFactory;
use Cake\Http\Session;
use Cake\I18n\I18n;
use Cake\ORM\Locator\TableLocator;
use Cake\Routing\Router;
use Closure;
use LogicException;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * Serve sequential requests in one process. Concurrent requests are unsupported.
 *
 * @experimental
 */
class HttpWorker
{
    protected ScopedContainerInterface $container;

    /**
     * @var \Closure(): void
     */
    protected Closure $resetRouter;

    /**
     * @var \Closure(): void
     */
    protected Closure $resetListeners;

    protected bool $busy = false;

    public function __construct(protected BaseApplication $app)
    {
        $manager = $app->getEventManager();
        if (!$manager instanceof EventManager) {
            throw new LogicException('HTTP workers require the CakePHP event manager.');
        }
        $this->resetListeners = $manager->collectListeners(static function () use ($app): void {
            $app->bootstrap();
            $app->pluginBootstrap();
        });
        $container = $app->getContainer();
        if (!$container instanceof ScopedContainerInterface) {
            throw new LogicException('HTTP workers require a scoped container.');
        }
        $this->container = $container;
        try {
            $container->resetScope();
        } finally {
            ($this->resetListeners)();
        }
        $this->resetRouter = Router::requestResetter();
    }

    /**
     * Send one response and release request state, including when dispatch or emission fails.
     *
     * @param callable(\Psr\Http\Message\ResponseInterface): void|null $send Defaults to SAPI emission.
     */
    public function serve(?ServerRequestInterface $request = null, ?callable $send = null): void
    {
        if ($this->busy) {
            throw new LogicException('Cannot handle overlapping requests.');
        }
        ConnectionManager::assertNoOpenTransactions();
        $tables = FactoryLocator::get('Table');
        if (!$tables instanceof TableLocator) {
            throw new LogicException('HTTP workers require a CakePHP table locator.');
        }
        $locator = $tables->forRequest();
        $restore = $this->container->preserveDefinitions(
            ServerRequest::class,
            ComponentRegistry::class,
            ContainerInterface::class,
        );
        $resetApp = $this->app->requestResetter();
        $resetConnections = ConnectionManager::requestResetter();
        $config = Configure::read();
        $locale = I18n::getLocale();
        $events = EventManager::instance();
        $manager = $this->app->getEventManager();
        $sessions = [];
        $track = static function (Session $session) use (&$sessions): void {
            $sessions[spl_object_id($session)] = $session;
        };
        $server = new Server($this->app);
        $this->busy = true;
        try {
            Session::trackStarted($track);
            $global = EventManager::instance($this->requestManager($events));
            assert($manager instanceof EventManager);
            $this->app->setEventManager($manager === $events ? $global : $this->requestManager($manager));
            FactoryLocator::add('Table', $locator);

            if ($request === null) {
                $request = ServerRequestFactory::fromGlobals();
            } else {
                $request = ServerRequestFactory::fromPsr7($request);
            }
            Router::setRequest($request);
            $this->container->add(ServerRequest::class, Router::getRequest(...))->setShared(false);
            $track($request->getSession());
            try {
                $response = $server->process($request);
            } finally {
                $effective = Router::getRequest()?->getSession();
                if ($effective !== null) {
                    $track($effective);
                }
                $this->closeSessions(array_reverse($sessions));
            }
            $send ??= new ResponseEmitter()->emit(...);
            $send($response);
            $server->terminate(Router::getRequest() ?? $request, $response);
        } finally {
            try {
                try {
                    $this->container->resetScope();
                } finally {
                    $active = array_filter($sessions, static fn(Session $session): bool => $session->started());
                    $this->closeSessions($active);
                }
            } finally {
                Session::trackStarted(null);
                ($this->resetListeners)();
                $restore();
                $resetApp();
                FactoryLocator::add('Table', $tables);
                EventManager::instance($events);
                $this->app->setEventManager($manager);
                ($this->resetRouter)();
                Configure::clear();
                Configure::write($config);
                I18n::setLocale($locale);
                unset($_SESSION);
                $resetConnections();
            }
            // A failed reset leaves this worker unavailable for subsequent requests.
            $this->busy = false;
        }
    }

    /**
     * @param array<\Cake\Http\Session> $sessions Original and downstream sessions.
     */
    protected function closeSessions(array $sessions): void
    {
        $failure = null;
        foreach ($sessions as $session) {
            try {
                $session->close();
            } catch (Throwable $exception) {
                $failure ??= $exception;
            }
        }
        if ($failure !== null) {
            throw $failure;
        }
    }

    protected function requestManager(EventManager $manager): EventManager
    {
        $copy = clone $manager;
        if ($manager->getEventList() !== null) {
            $copy->setEventList(new EventList());
            $copy->trackEvents($manager->isTrackingEvents());
        }

        return $copy;
    }
}
