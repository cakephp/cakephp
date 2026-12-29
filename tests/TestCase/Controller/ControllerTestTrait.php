<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\Controller;

use Cake\Controller\Controller;
use Cake\Controller\ControllerContext;
use Cake\Http\ServerRequest;

trait ControllerTestTrait
{
    private function createController(ServerRequest $request = new ServerRequest()): Controller
    {
        return new Controller(new ControllerContext($request));
    }
}
