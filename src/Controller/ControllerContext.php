<?php
declare(strict_types=1);

namespace Cake\Controller;

use Cake\Event\EventManager;
use Cake\Event\EventManagerInterface;
use Cake\Http\ServerRequest;

/**
 * Framework dependencies for a single controller instance.
 */
class ControllerContext
{
    public function __construct(
        public readonly ServerRequest $request,
        public readonly ComponentRegistry $components = new ComponentRegistry(),
        public readonly EventManagerInterface $eventManager = new EventManager(),
    ) {
    }
}
