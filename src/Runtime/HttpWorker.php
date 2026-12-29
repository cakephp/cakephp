<?php
declare(strict_types=1);

namespace Cake\Runtime;

use Cake\Container\ScopedContainerInterface;
use Cake\Controller\ComponentRegistry;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\FactoryLocator;
use Cake\Event\EventManager;
use Cake\Http\BaseApplication;
use Cake\Http\ResponseEmitter;
use Cake\Http\Runner;
use Cake\Http\Server;
use Cake\Http\ServerRequest;
use Cake\Http\ServerRequestFactory;
use Cake\I18n\I18n;
use Cake\ORM\Locator\TableLocator;
use Cake\Routing\Router;
use Closure;
use LogicException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Serve sequential requests in one process. Concurrent requests are unsupported.
 *
 * @experimental
 */
class HttpWorker extends Server
{
    protected ScopedContainerInterface $container;

    /**
     * @var \Closure(): void
     */
    protected Closure $resetRouter;

    protected bool $busy = false;

    public function __construct(BaseApplication $app)
    {
        parent::__construct($app);
        $this->bootstrap();
        $container = $app->getContainer();
        if (!$container instanceof ScopedContainerInterface) {
            throw new LogicException('HTTP workers require a scoped container.');
        }
        $this->container = $container;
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
        $config = Configure::read();
        $locale = I18n::getLocale();
        $events = EventManager::instance();
        $manager = $this->getEventManager();
        $tables = FactoryLocator::get('Table');
        $this->busy = true;
        try {
            $global = EventManager::instance(clone $events);
            $this->setEventManager($manager === $events ? $global : clone $manager);
            if ($tables instanceof TableLocator) {
                $locator = clone $tables;
                $locator->clear();
                $locator->setConfig($tables->getConfig());
                FactoryLocator::add('Table', $locator);
            }

            if ($request === null) {
                $request = ServerRequestFactory::fromGlobals();
            } else {
                $request = ServerRequestFactory::fromPsr7($request);
            }
            Router::setRequest($request);
            $this->container->add(ServerRequest::class, $request);
            try {
                $response = $this->process($request);
            } finally {
                $request->getSession()->close();
            }
            $send ??= new ResponseEmitter()->emit(...);
            $send($response);
            $this->terminate(Router::getRequest() ?? $request, $response);
        } finally {
            $this->runner = new Runner();
            $this->container->add(ServerRequest::class);
            if ($this->container->hasDefinition(ComponentRegistry::class)) {
                $this->container->add(ComponentRegistry::class);
            }
            if ($tables instanceof TableLocator) {
                FactoryLocator::add('Table', $tables);
            }
            EventManager::instance($events);
            $this->setEventManager($manager);
            ($this->resetRouter)();
            Configure::clear();
            Configure::write($config);
            I18n::setLocale($locale);
            unset($_SESSION);
            // A failed reset leaves this worker unavailable for subsequent requests.
            try {
                $this->container->resetScope();
            } finally {
                ConnectionManager::rollbackTransactions();
            }
            $this->busy = false;
        }
    }
}
