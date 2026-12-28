<?php
declare(strict_types=1);

namespace TestApp\Controller;

use Cake\Controller\ComponentRegistry;
use Cake\Controller\Controller;
use Cake\Http\ServerRequest;
use stdClass;
use TestApp\ReflectionDependency;

/**
 * Exercises constructor injection before the initialization hook runs.
 */
class PromotedDependenciesController extends Controller
{
    public function __construct(
        ServerRequest $serverRequest,
        ComponentRegistry $registry,
        public readonly stdClass $service,
        public readonly ReflectionDependency $dependency,
    ) {
        parent::__construct($serverRequest, $registry);
    }

    public function initialize(): void
    {
        $this->service->registry = $this->components();
    }
}
