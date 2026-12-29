<?php
declare(strict_types=1);

namespace TestApp\Error\Renderer;

use Cake\Controller\Controller;
use Cake\Controller\ControllerContext;
use Cake\Error\Renderer\WebExceptionRenderer;
use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Exception;
use TestApp\Controller\TestAppsErrorController;

class TestAppsExceptionRenderer extends WebExceptionRenderer
{
    /**
     * @inheritDoc
     */
    protected function getController(): Controller
    {
        $request = $this->request ?: Router::getRequest();
        $request ??= new ServerRequest();
        try {
            $controller = new TestAppsErrorController(new ControllerContext($request));
            $controller->viewBuilder()->setLayout('banana');
        } catch (Exception) {
            $controller = new Controller(new ControllerContext($request));
            $controller->viewBuilder()->setTemplatePath('Error');
        }

        return $controller;
    }
}
