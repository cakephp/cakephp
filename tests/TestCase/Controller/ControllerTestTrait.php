<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\Controller;

use Cake\Controller\ComponentRegistry;
use Cake\Controller\Controller;
use Cake\Event\EventManager;
use Cake\Http\ServerRequest;

trait ControllerTestTrait
{
    private function createController(ServerRequest $request = new ServerRequest()): Controller
    {
        return new Controller($request, new ComponentRegistry(), new EventManager());
    }
}
