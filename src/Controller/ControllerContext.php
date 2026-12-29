<?php
declare(strict_types=1);

namespace Cake\Controller;

use Cake\Event\EventManager;
use Cake\Event\EventManagerInterface;
use Cake\Http\ServerRequest;

/**
 * Framework dependencies for a single controller instance.
 */
readonly class ControllerContext
{
    public function __construct(
        public ServerRequest $request,
        public ComponentRegistry $components = new ComponentRegistry(),
        public EventManagerInterface $eventManager = new EventManager(),
    ) {
    }
}
