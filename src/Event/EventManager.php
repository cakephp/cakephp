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
 * @since         2.1.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Event;

use Cake\Container\ContainerInterface;
use Closure;
use InvalidArgumentException;
use WeakMap;

/**
 * The event manager is responsible for keeping track of event listeners, passing the correct
 * data to them, and firing them in the correct order, when associated events are triggered. You
 * can create multiple instances of this object to manage local events or keep a single instance
 * and pass it around to manage all events in your app.
 */
class EventManager implements EventManagerInterface
{
    /**
     * The default priority queue value for new, attached listeners
     */
    public static int $defaultPriority = 10;

    /**
     * The globally available instance, used for dispatching events attached from any scope
     */
    protected static ?self $generalManager = null;

    /**
     * List of listener callbacks associated to
     *
     * @var array<string, array<int, array<array{callable: callable}>>>
     */
    protected array $listeners = [];

    /**
     * Internal flag to distinguish a common manager from the singleton
     */
    protected bool $isGlobal = false;

    /**
     * The event list object.
     *
     * @var \Cake\Event\EventList<object>|null
     */
    protected ?EventList $eventList = null;

    /**
     * Enables automatic adding of events to the event list object if it is present.
     */
    protected bool $trackEvents = false;

    private bool $collectingListeners;

    /**
     * @var array<int, array<string, array>>
     */
    private array $workerHandlers;

    /**
     * @var \WeakMap<\Closure, \Closure(): \Closure>
     */
    private WeakMap $workerCallbacks;

    /**
     * Register worker listeners in bootstrap order and return their scope cleanup.
     *
     * @internal
     * @return \Closure(): void
     */
    public function collectListeners(Closure $bootstrap): Closure
    {
        $this->collectingListeners = true;
        $this->workerHandlers = [];
        try {
            $bootstrap();
        } finally {
            unset($this->collectingListeners);
        }

        return function (): void {
            $this->workerHandlers = [];
        };
    }

    /**
     * Keep each handler's position and priority while releasing its subscriber between requests.
     *
     * @internal
     * @param class-string<\Cake\Event\EventListenerInterface> $listener Listener class.
     */
    public function registerWorkerListener(string $listener, ContainerInterface $container): bool
    {
        if (!isset($this->collectingListeners)) {
            return false;
        }
        $resolve = function () use ($container, $listener): array {
            $subscriber = $container->get($listener);
            $handlers = [];
            foreach ($subscriber->implementedEvents() as $key => $config) {
                $handlers[$key] = $this->normalizeHandlers($subscriber, $config);
            }

            return $handlers;
        };
        $id = count($this->workerHandlers);
        $this->workerHandlers[$id] = $resolve();
        foreach ($this->workerHandlers[$id] as $key => $entries) {
            foreach ($entries as $index => $entry) {
                $handler = function () use ($id, $resolve, $key, $index): Closure {
                    $this->workerHandlers[$id] ??= $resolve();

                    return $this->workerHandlers[$id][$key][$index]['callable'];
                };
                $callback = static function (...$args) use ($handler): void {
                    $handler()(...$args);
                };
                $this->workerCallbacks ??= new WeakMap();
                $this->workerCallbacks[$callback] = $handler;
                $this->on($key, $callback, $entry['settings']);
            }
        }

        return true;
    }

    /**
     * Returns the globally available instance of a Cake\Event\EventManager
     * this is used for dispatching events attached from outside the scope
     * other managers were created. Usually for creating hook systems or inter-class
     * communication
     *
     * If called with the first parameter, it will be set as the globally available instance
     *
     * @param \Cake\Event\EventManager|null $manager Event manager instance.
     * @return \Cake\Event\EventManager The global event manager
     */
    public static function instance(?self $manager = null): self
    {
        if ($manager === null && static::$generalManager) {
            return static::$generalManager;
        }

        if ($manager instanceof self) {
            static::$generalManager = $manager;
        }
        static::$generalManager ??= new self();
        static::$generalManager->isGlobal = true;

        return static::$generalManager;
    }

    /**
     * @inheritDoc
     */
    public function on(
        EventListenerInterface|string $eventKey,
        ?callable $callable = null,
        array $options = [],
    ): static {
        if ($eventKey instanceof EventListenerInterface) {
            $this->attachSubscriber($eventKey);

            return $this;
        }

        if ($callable === null) {
            throw new InvalidArgumentException(
                '`EventManager::on()` requires `callable` to be set when `eventKey` is a string.',
            );
        }

        $priority = $options['priority'] ?? static::$defaultPriority;
        $this->listeners[$eventKey][$priority][] = [
            'callable' => $callable(...),
        ];

        return $this;
    }

    /**
     * Auxiliary function to attach all implemented callbacks of a Cake\Event\EventListenerInterface class instance
     * as individual methods on this manager
     *
     * @param \Cake\Event\EventListenerInterface $subscriber Event listener.
     */
    protected function attachSubscriber(EventListenerInterface $subscriber): void
    {
        foreach ($subscriber->implementedEvents() as $eventKey => $handlers) {
            foreach ($this->normalizeHandlers($subscriber, $handlers) as $handler) {
                $this->on($eventKey, $handler['callable'], $handler['settings']);
            }
        }
    }

    /**
     * @inheritDoc
     */
    public function off(
        EventListenerInterface|callable|string $eventKey,
        EventListenerInterface|callable|null $callable = null,
    ): static {
        if ($eventKey instanceof EventListenerInterface) {
            $this->detachSubscriber($eventKey);

            return $this;
        }

        if (!is_string($eventKey)) {
            foreach (array_keys($this->listeners) as $name) {
                $this->off($name, $eventKey);
            }

            return $this;
        }

        if ($callable instanceof EventListenerInterface) {
            $this->detachSubscriber($callable, $eventKey);

            return $this;
        }

        if ($callable === null) {
            unset($this->listeners[$eventKey]);

            return $this;
        }

        if (!isset($this->listeners[$eventKey])) {
            return $this;
        }

        // Each first-class callable is a new Closure, so equal callables only match with a loose comparison.
        $callable = $callable(...);
        foreach ($this->listeners[$eventKey] as $priority => $callables) {
            foreach ($callables as $k => $callback) {
                $handler = $this->workerCallbacks[$callback['callable']] ?? null;
                if ($callback['callable'] == $callable || ($handler !== null && $handler() == $callable)) {
                    unset($this->listeners[$eventKey][$priority][$k]);
                    break;
                }
            }
        }

        return $this;
    }

    /**
     * Auxiliary function to help detach all listeners provided by an object implementing EventListenerInterface
     *
     * @param \Cake\Event\EventListenerInterface $subscriber the subscriber to be detached
     * @param string|null $eventKey optional event key name to unsubscribe the listener from
     */
    protected function detachSubscriber(EventListenerInterface $subscriber, ?string $eventKey = null): void
    {
        $events = $subscriber->implementedEvents();
        if ($eventKey && empty($events[$eventKey])) {
            return;
        }
        if ($eventKey) {
            $events = [$eventKey => $events[$eventKey]];
        }
        foreach ($events as $key => $handlers) {
            foreach ($this->normalizeHandlers($subscriber, $handlers) as $handler) {
                $this->off($key, $handler['callable']);
            }
        }
    }

    /**
     * Builds an array of normalized handlers.
     *
     * A normalized handler is an array with these keys:
     *
     *  - `callable` - The event handler closure
     *  - `settings` - The event handler settings
     *
     * @param \Cake\Event\EventListenerInterface $subscriber Event subscriber
     * @param callable|array|string $handlers Event handlers
     * @return array<array{callable: \Closure, settings: array}>
     */
    protected function normalizeHandlers(
        EventListenerInterface $subscriber,
        callable|array|string $handlers,
    ): array {
        // Check if an array of handlers not single handler config array
        if (is_array($handlers) && !isset($handlers['callable'])) {
            foreach ($handlers as &$handler) {
                $handler = $this->normalizeHandler($subscriber, $handler);
            }

            return $handlers;
        }

        return [$this->normalizeHandler($subscriber, $handlers)];
    }

    /**
     * Builds a single normalized handler.
     *
     * A normalized handler is an array with these keys:
     *
     *  - `callable` - The event handler closure
     *  - `settings` - The event handler settings
     *
     * @param \Cake\Event\EventListenerInterface $subscriber Event subscriber
     * @param callable|array|string $handler Event handler
     * @return array{callable: \Closure, settings: array}
     */
    protected function normalizeHandler(
        EventListenerInterface $subscriber,
        callable|array|string $handler,
    ): array {
        $callable = $handler;
        $settings = [];

        if (is_array($handler)) {
            assert(isset($handler['callable']), 'Event handler array must contain a `callable` key.');
            $callable = $handler['callable'];
            $settings = $handler;
            unset($settings['callable']);
        }

        if (is_string($callable)) {
            $callable = $subscriber->{$callable}(...);
        }

        return ['callable' => $callable, 'settings' => $settings];
    }

    /**
     * @inheritDoc
     */
    public function dispatch(EventInterface|string $event): EventInterface
    {
        if (is_string($event)) {
            $event = new Event($event);
        }

        $listeners = $this->listeners($event->getName());

        if ($this->trackEvents) {
            $this->addEventToList($event);
        }

        if (!$this->isGlobal && static::instance()->isTrackingEvents()) {
            static::instance()->addEventToList($event);
        }

        if ($listeners === []) {
            return $event;
        }

        foreach ($listeners as $listener) {
            if ($event->isStopped()) {
                break;
            }

            $this->callListener($listener['callable'], $event);
        }

        return $event;
    }

    /**
     * @template TSubject of object
     * @param \Closure $listener The listener to trigger.
     * @param \Cake\Event\EventInterface<TSubject> $event Event instance.
     */
    protected function callListener(Closure $listener, EventInterface $event): void
    {
        $listener($event, ...array_values($event->getData()));

        if ($event->getResult() === false) {
            $event->stopPropagation();
        }
    }

    /**
     * @inheritDoc
     */
    public function listeners(string $eventKey): array
    {
        $localListeners = [];
        if (!$this->isGlobal) {
            $localListeners = $this->prioritisedListeners($eventKey);
        }
        $globalListeners = static::instance()->prioritisedListeners($eventKey);

        $priorities = array_merge(array_keys($globalListeners), array_keys($localListeners));
        $priorities = array_unique($priorities);
        asort($priorities);

        $result = [];
        foreach ($priorities as $priority) {
            if (isset($globalListeners[$priority])) {
                $result = array_merge($result, $globalListeners[$priority]);
            }
            if (isset($localListeners[$priority])) {
                $result = array_merge($result, $localListeners[$priority]);
            }
        }

        return $result;
    }

    /**
     * Returns the listeners for the specified event key indexed by priority
     */
    public function prioritisedListeners(string $eventKey): array
    {
        if (empty($this->listeners[$eventKey])) {
            return [];
        }

        return $this->listeners[$eventKey];
    }

    /**
     * Returns the listeners matching a specified pattern
     *
     * @param string $eventKeyPattern Pattern to match.
     */
    public function matchingListeners(string $eventKeyPattern): array
    {
        $matchPattern = '/' . preg_quote($eventKeyPattern, '/') . '/';

        return array_intersect_key(
            $this->listeners,
            array_flip(
                preg_grep($matchPattern, array_keys($this->listeners), 0) ?: [],
            ),
        );
    }

    /**
     * Returns the event list.
     *
     * @return \Cake\Event\EventList<object>|null
     */
    public function getEventList(): ?EventList
    {
        return $this->eventList;
    }

    /**
     * Adds an event to the list if the event list object is present.
     *
     * @template TSubject of object
     * @param \Cake\Event\EventInterface<TSubject> $event An event to add to the list.
     * @return $this
     */
    public function addEventToList(EventInterface $event): static
    {
        $this->eventList?->add($event);

        return $this;
    }

    /**
     * Enables / disables event tracking at runtime.
     *
     * @param bool $enabled True or false to enable / disable it.
     * @return $this
     */
    public function trackEvents(bool $enabled): static
    {
        $this->trackEvents = $enabled;

        return $this;
    }

    /**
     * Returns whether this manager is set up to track events
     */
    public function isTrackingEvents(): bool
    {
        return $this->trackEvents && $this->eventList;
    }

    /**
     * Enables the listing of dispatched events.
     *
     * @param \Cake\Event\EventList<object> $eventList The event list object to use.
     * @return $this
     */
    public function setEventList(EventList $eventList): static
    {
        $this->eventList = $eventList;
        $this->trackEvents = true;

        return $this;
    }

    /**
     * Disables the listing of dispatched events.
     *
     * @return $this
     */
    public function unsetEventList(): static
    {
        $this->eventList = null;
        $this->trackEvents = false;

        return $this;
    }

    /**
     * Registers event listeners declared via PHP attributes onto this event manager.
     *
     * Reads EventListener attribute metadata from the configured AttributeResolver
     * collection and registers the resolved callables.
     *
     * ### Example
     *
     * ```php
     * $eventManager = new EventManager();
     * $eventManager->registerAttributeListeners();
     * ```
     *
     * @param string $config Attribute resolver config name.
     * @param callable|null $listenerResolver Resolver used to create listener instances.
     * @param callable|null $managerResolver Resolver used to resolve named event managers.
     * @return $this
     */
    public function registerAttributeListeners(
        string $config = 'default',
        ?callable $listenerResolver = null,
        ?callable $managerResolver = null,
    ): static {
        $connector = new AttributeEventListenerConnector($this, $listenerResolver, $managerResolver);
        $connector->connect($config);

        return $this;
    }

    /**
     * Debug friendly object properties.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $properties = get_object_vars($this);
        $properties['generalManager'] = '(object) EventManager';
        $properties['listeners'] = [];
        foreach ($this->listeners as $key => $priorities) {
            $listenerCount = 0;
            foreach ($priorities as $listeners) {
                $listenerCount += count($listeners);
            }
            $properties['listeners'][$key] = $listenerCount . ' listener(s)';
        }
        if ($this->eventList) {
            foreach ($this->eventList as $event) {
                $subject = $event->getSubject();
                if ($subject) {
                    $properties['dispatchedEvents'][] = $event->getName() . ' with subject ' . $subject::class;
                } else {
                    $properties['dispatchedEvents'][] = $event->getName() . ' with no subject';
                }
            }
        } else {
            $properties['dispatchedEvents'] = null;
        }
        unset($properties['eventList']);

        return $properties;
    }
}
