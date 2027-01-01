<?php
declare(strict_types=1);

namespace TestApp\Controller;

use Cake\Controller\Controller;
use Cake\Controller\ControllerContext;
use stdClass;
use TestApp\ReflectionDependency;

/**
 * Exercises constructor injection before the initialization hook runs.
 */
class PromotedDependenciesController extends Controller
{
    public function __construct(
        ControllerContext $context,
        public readonly stdClass $service,
        public readonly ReflectionDependency $dependency,
    ) {
        parent::__construct($context);
    }

    public function initialize(): void
    {
        $this->service->registry = $this->components();
    }
}
