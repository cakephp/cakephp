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
 * @since         3.3.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Controller;

use Cake\Container\Container;
use Cake\Controller\Component\FlashComponent;
use Cake\Controller\ComponentRegistry;
use Cake\Controller\ControllerContext;
use Cake\Controller\ControllerFactory;
use Cake\Controller\Exception\InvalidParameterException;
use Cake\Event\EventManager;
use Cake\Event\EventManagerInterface;
use Cake\Http\Exception\MissingControllerException;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use Company\TestPluginThree\Controller\OvensController;
use stdClass;
use TestApp\Controller\Admin\PostsController;
use TestApp\Controller\Admin\Sub\PostsController as SubPostsController;
use TestApp\Controller\CakesController;
use TestApp\Controller\DependenciesController;
use TestApp\Controller\PromotedDependenciesController;
use TestApp\ReflectionDependency;
use TestPlugin\Controller\Admin\CommentsController;
use TestPlugin\Controller\TestPluginController;

/**
 * Test case for ControllerFactory.
 */
class ControllerFactoryTest extends TestCase
{
    /**
     * @var \Cake\Controller\ControllerFactory
     */
    protected $factory;

    /**
     * @var \Cake\Container\Container
     */
    protected $container;

    protected function setUp(): void
    {
        parent::setUp();
        static::setAppNamespace();
        $this->container = new Container();
        $this->factory = new ControllerFactory($this->container);
    }

    /**
     * Test building an application controller
     */
    public function testApplicationController(): void
    {
        $request = new ServerRequest([
            'url' => 'cakes/index',
            'params' => [
                'controller' => 'Cakes',
                'action' => 'index',
            ],
        ]);
        $result = $this->factory->create($request);
        $this->assertInstanceOf(CakesController::class, $result);
        $this->assertSame($request, $result->getRequest());
    }

    public function testCreateFromClassPreservesOriginalRequest(): void
    {
        $request = new ServerRequest(['params' => ['controller' => 'Articles']]);
        $events = new EventManager();
        $this->container->addShared(EventManagerInterface::class, $events);

        $controller = $this->factory->createFromClass(CakesController::class, $request);

        $this->assertInstanceOf(CakesController::class, $controller);
        $this->assertSame($request, $controller->getRequest());
        $this->assertSame($events, $controller->getEventManager());
        $this->assertSame($controller, $controller->components()->getController());
    }

    /**
     * Test building a prefixed app controller.
     */
    public function testPrefixedAppController(): void
    {
        $request = new ServerRequest([
            'url' => 'admin/posts/index',
            'params' => [
                'prefix' => 'Admin',
                'controller' => 'Posts',
                'action' => 'index',
            ],
        ]);
        $result = $this->factory->create($request);
        $this->assertInstanceOf(
            PostsController::class,
            $result,
        );
        $this->assertSame($request, $result->getRequest());
    }

    /**
     * Test building a nested prefix app controller
     */
    public function testNestedPrefixedAppController(): void
    {
        $request = new ServerRequest([
            'url' => 'admin/sub/posts/index',
            'params' => [
                'prefix' => 'Admin/Sub',
                'controller' => 'Posts',
                'action' => 'index',
            ],
        ]);
        $result = $this->factory->create($request);
        $this->assertInstanceOf(
            SubPostsController::class,
            $result,
        );
        $this->assertSame($request, $result->getRequest());
    }

    /**
     * Test building a plugin controller
     */
    public function testPluginController(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin/test_plugin/index',
            'params' => [
                'plugin' => 'TestPlugin',
                'controller' => 'TestPlugin',
                'action' => 'index',
            ],
        ]);
        $result = $this->factory->create($request);
        $this->assertInstanceOf(
            TestPluginController::class,
            $result,
        );
        $this->assertSame($request, $result->getRequest());
    }

    /**
     * Test building a vendored plugin controller.
     */
    public function testVendorPluginController(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/ovens/index',
            'params' => [
                'plugin' => 'Company/TestPluginThree',
                'controller' => 'Ovens',
                'action' => 'index',
            ],
        ]);
        $result = $this->factory->create($request);
        $this->assertInstanceOf(
            OvensController::class,
            $result,
        );
        $this->assertSame($request, $result->getRequest());
    }

    /**
     * Test building a prefixed plugin controller
     */
    public function testPrefixedPluginController(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin/admin/comments',
            'params' => [
                'prefix' => 'Admin',
                'plugin' => 'TestPlugin',
                'controller' => 'Comments',
                'action' => 'index',
            ],
        ]);
        $result = $this->factory->create($request);
        $this->assertInstanceOf(
            CommentsController::class,
            $result,
        );
        $this->assertSame($request, $result->getRequest());
    }

    public function testAbstractClassFailure(): void
    {
        $this->expectException(MissingControllerException::class);
        $this->expectExceptionMessage('Controller class `Abstract` could not be found.');
        $request = new ServerRequest([
            'url' => 'abstract/index',
            'params' => [
                'controller' => 'Abstract',
                'action' => 'index',
            ],
        ]);
        $this->factory->create($request);
    }

    public function testInterfaceFailure(): void
    {
        $this->expectException(MissingControllerException::class);
        $this->expectExceptionMessage('Controller class `Interface` could not be found.');
        $request = new ServerRequest([
            'url' => 'interface/index',
            'params' => [
                'controller' => 'Interface',
                'action' => 'index',
            ],
        ]);
        $this->factory->create($request);
    }

    public function testMissingClassFailure(): void
    {
        $this->expectException(MissingControllerException::class);
        $this->expectExceptionMessage('Controller class `Invisible` could not be found.');
        $request = new ServerRequest([
            'url' => 'interface/index',
            'params' => [
                'controller' => 'Invisible',
                'action' => 'index',
            ],
        ]);
        $this->factory->create($request);
    }

    public function testSlashedControllerFailure(): void
    {
        $this->expectException(MissingControllerException::class);
        $this->expectExceptionMessage('Controller class `Admin/Posts` could not be found.');
        $request = new ServerRequest([
            'url' => 'admin/posts/index',
            'params' => [
                'controller' => 'Admin/Posts',
                'action' => 'index',
            ],
        ]);
        $this->factory->create($request);
    }

    public function testAbsoluteReferenceFailure(): void
    {
        $this->expectException(MissingControllerException::class);
        $this->expectExceptionMessage('Controller class `TestApp\Controller\CakesController` could not be found.');
        $request = new ServerRequest([
            'url' => 'interface/index',
            'params' => [
                'controller' => CakesController::class,
                'action' => 'index',
            ],
        ]);
        $this->factory->create($request);
    }

    public function testCreateUsesRegisteredDependencies(): void
    {
        $components = new ComponentRegistry();
        $events = new EventManager();
        $this->container->addShared(ComponentRegistry::class, $components);
        $this->container->addShared(EventManagerInterface::class, $events);
        $request = new ServerRequest(['params' => ['controller' => 'Cakes']]);

        $controller = $this->factory->create($request);

        $this->assertSame($components, $controller->components());
        $this->assertSame($events, $controller->getEventManager());
        $this->assertSame($events, $components->getEventManager());
        $this->assertSame($controller, $components->getController());
    }

    public function testCreateUsesFreshDefaultsPerController(): void
    {
        $request = new ServerRequest(['params' => ['controller' => 'Cakes']]);
        $first = $this->factory->create($request);
        $second = $this->factory->create($request);

        $this->assertNotSame($first->components(), $second->components());
        $this->assertNotSame($first->getEventManager(), $second->getEventManager());
        $this->assertSame($first, $first->components()->getController());
        $this->assertSame($second->components(), $this->container->get(ComponentRegistry::class));
    }

    public function testNonSharedRegistryIsSharedWithComponents(): void
    {
        $this->container->add(
            ComponentRegistry::class,
            fn(): ComponentRegistry => new ComponentRegistry(container: $this->container),
        );
        $request = new ServerRequest(['params' => ['controller' => 'ComponentTest']]);

        $controller = $this->factory->create($request);

        $this->assertSame($controller, $controller->loadComponent('Flash')->getController());
        $this->assertSame($controller->components(), $this->container->get(ComponentRegistry::class));
    }

    public function testRegisteredRegistryInstanceDoesNotReuseLoadedComponents(): void
    {
        $registry = new ComponentRegistry(container: $this->container);
        $this->container->addShared(ComponentRegistry::class, $registry);
        $request = new ServerRequest(['params' => ['controller' => 'Cakes']]);

        $first = $this->factory->create($request);
        $first->loadComponent('FormProtection');
        $first->startupProcess();
        $second = $this->factory->create($request);
        $second->loadComponent('FormProtection');
        $second->startupProcess();

        $this->assertNotNull($first->getRequest()->getAttribute('formTokenData'));
        $this->assertNotNull($second->getRequest()->getAttribute('formTokenData'));
        $this->assertSame($first, $first->components()->getController());
        $this->assertSame($second, $second->components()->getController());
    }

    public function testFallbackEventManagerIsLocalToEachController(): void
    {
        $this->container->addShared(EventManager::class, new EventManager());
        $request = new ServerRequest(['params' => ['controller' => 'Cakes']]);
        $first = $this->factory->create($request);
        $first->getEventManager()->on('Controller.initialize', function (): void {
            $this->fail('The second controller triggered a listener on the first controller.');
        });

        $second = $this->factory->create($request);
        $second->startupProcess();

        $this->assertFalse($this->container->hasDefinition(EventManagerInterface::class));
        $this->assertNotSame($first->getEventManager(), $second->getEventManager());
    }

    public function testActionReceivesCurrentContextAfterRegisteredController(): void
    {
        $this->container->add(CakesController::class)->addArgument(ControllerContext::class);
        $this->factory->create(new ServerRequest(['params' => ['controller' => 'Cakes']]));

        $request = new ServerRequest(['params' => ['controller' => 'Dependencies', 'action' => 'context']]);
        $controller = $this->factory->create($request);
        $response = $this->factory->invoke($controller);

        $this->assertSame('Dependencies', (string)$response->getBody());
    }

    public function testPromotedConstructorDependencies(): void
    {
        $service = new stdClass();
        $this->container->addShared(stdClass::class, $service);
        $this->container->add(PromotedDependenciesController::class)
            ->addArgument(ControllerContext::class)
            ->addArgument(stdClass::class)
            ->addArgument(ReflectionDependency::class);
        $request = new ServerRequest(['params' => ['controller' => 'PromotedDependencies']]);

        $controller = $this->factory->create($request);

        $this->assertInstanceOf(PromotedDependenciesController::class, $controller);
        $this->assertSame($request, $controller->getRequest());
        $this->assertSame($service, $controller->service);
        $this->assertInstanceOf(ReflectionDependency::class, $controller->dependency);
        $this->assertSame($this->container->get(ComponentRegistry::class), $service->registry);
        $this->assertSame($controller, $controller->components()->getController());
    }

    /**
     * Optional services keep their defaults without an explicit controller definition.
     */
    public function testCreateWithContainerDependenciesNoController(): void
    {
        $this->container->add(stdClass::class, json_decode('{"key":"value"}'));

        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/index',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'index',
            ],
        ]);
        $controller = $this->factory->create($request);
        $this->assertNull($controller->inject);
    }

    /**
     * Test create() injecting dependencies on defined controllers.
     */
    public function testCreateWithContainerDependenciesWithController(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/index',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'index',
            ],
        ]);
        $this->container->add(stdClass::class, json_decode('{"key":"value"}'));
        $this->container->add(DependenciesController::class)
            ->addArgument(ControllerContext::class)
            ->addArgument(stdClass::class);

        $controller = $this->factory->create($request);
        $this->assertInstanceOf(DependenciesController::class, $controller);
        $this->assertSame($controller->inject, $this->container->get(stdClass::class));
    }

    /**
     * Test building controller name when passing no controller name
     */
    public function testGetControllerClassNoControllerName(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/ovens/index',
            'params' => [
                'plugin' => 'Company/TestPluginThree',
                'controller' => 'Ovens',
                'action' => 'index',
            ],
        ]);
        $result = $this->factory->getControllerClass($request);
        $this->assertSame(OvensController::class, $result);
    }

    public function testInvokeAutoRender(): void
    {
        $request = new ServerRequest([
            'url' => 'posts',
            'params' => [
                'controller' => 'Posts',
                'action' => 'index',
                'pass' => [],
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);

        $this->assertInstanceOf(Response::class, $result);
        $this->assertStringContainsString('posts index', (string)$result->getBody());
    }

    /**
     * Test dispatch with autorender=false
     */
    public function testInvokeAutoRenderFalse(): void
    {
        $request = new ServerRequest([
            'url' => 'posts',
            'params' => [
                'controller' => 'Cakes',
                'action' => 'noRender',
                'pass' => [],
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);

        $this->assertInstanceOf(Response::class, $result);
        $this->assertStringContainsString('autoRender false body', (string)$result->getBody());
    }

    /**
     * Ensure that a controller's startup event can stop the request.
     */
    public function testStartupProcessAbort(): void
    {
        $request = new ServerRequest([
            'url' => 'cakes/index',
            'params' => [
                'plugin' => null,
                'controller' => 'Cakes',
                'action' => 'index',
                'stop' => 'startup',
                'pass' => [],
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);

        $this->assertSame('startup stop', (string)$result->getBody());
    }

    /**
     * Ensure that a controllers startup process can emit a response
     */
    public function testShutdownProcessResponse(): void
    {
        $request = new ServerRequest([
            'url' => 'cakes/index',
            'params' => [
                'plugin' => null,
                'controller' => 'Cakes',
                'action' => 'index',
                'stop' => 'shutdown',
                'pass' => [],
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);

        $this->assertSame('shutdown stop', (string)$result->getBody());
    }

    /**
     * Ensure that a controllers startup process can emit a response
     */
    public function testInvokeInjectOptionalParameterDefined(): void
    {
        $this->container->add(stdClass::class, json_decode('{"key":"value"}'));
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/optionalDep',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'optionalDep',
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody());

        $this->assertNotNull($data);
        $this->assertNull($data->any);
        $this->assertNull($data->str);
        $this->assertSame('value', $data->dep->key);
    }

    /**
     * Ensure that a controllers startup process can emit a response
     */
    public function testInvokeInjectParametersOptionalNotDefined(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/index',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'optionalDep',
            ],
        ]);
        $controller = $this->factory->create($request);

        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody());

        $this->assertNotNull($data);
        $this->assertNull($data->any);
        $this->assertNull($data->str);
        $this->assertNull($data->dep);
    }

    /**
     * Test invoke passing basic typed data from pass parameters.
     */
    public function testInvokeInjectParametersOptionalWithPassedParameters(): void
    {
        $this->container->add(stdClass::class, json_decode('{"key":"value"}'));
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/optionalDep',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'optionalDep',
                'pass' => ['one', 'two'],
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody());

        $this->assertNotNull($data);
        $this->assertSame('one', $data->any);
        $this->assertSame('two', $data->str);
        $this->assertSame('value', $data->dep->key);
    }

    /**
     * Test invoke passing named data from pass parameters.
     */
    public function testInvokeInjectParametersOptionalWithNamedPassedParameters(): void
    {
        $this->container->add(stdClass::class, json_decode('{"key":"value"}'));
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/optionalDep',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'optionalDep',
                'pass' => ['str' => 'two', 'any' => 'one'],
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody());

        $this->assertNotNull($data);
        $this->assertSame('one', $data->any);
        $this->assertSame('two', $data->str);
        $this->assertSame('value', $data->dep->key);
    }

    /**
     * Test invoke coercing named pass parameters for scalar typed arguments.
     */
    public function testInvokeInjectParametersRequiredTypedWithNamedPassedParameters(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/required_typed',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requiredTyped',
                'pass' => [
                    'three' => '0',
                    'one' => '1.1',
                    'four' => 'foo,bar',
                    'two' => '2',
                ],
            ],
        ]);
        $controller = $this->factory->create($request);
        $response = $this->factory->invoke($controller);

        $expected = ['one' => 1.1, 'two' => 2, 'three' => false, 'four' => ['foo', 'bar']];
        $data = json_decode((string)$response->getBody(), true);
        $this->assertSame($expected, $data);
    }

    /**
     * Test invoke applying args-by-name metadata to positional pass parameters.
     */
    public function testInvokeInjectParametersOptionalWithArgsByNameMap(): void
    {
        $this->container->add(stdClass::class, json_decode('{"key":"value"}'));
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/optionalDep',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'optionalDep',
                'pass' => ['two', 'one'],
                '_argsByName' => ['str' => 0, 'any' => 1],
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody());

        $this->assertNotNull($data);
        $this->assertSame('one', $data->any);
        $this->assertSame('two', $data->str);
        $this->assertSame('value', $data->dep->key);
    }

    /**
     * Test invoke applying args-by-name metadata when a mapped index is missing.
     */
    public function testInvokeInjectParametersOptionalWithSparseArgsByNameMap(): void
    {
        $this->container->add(stdClass::class, json_decode('{"key":"value"}'));
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/optionalDep',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'optionalDep',
                'pass' => ['two', 'one'],
                '_argsByName' => ['str' => 0, 'missing' => 2, 'any' => 1],
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody());

        $this->assertNotNull($data);
        $this->assertSame('one', $data->any);
        $this->assertSame('two', $data->str);
        $this->assertSame('value', $data->dep->key);
    }

    /**
     * Test invoke injecting typed dependencies from named pass parameters.
     */
    public function testInvokeInjectParametersRequiredWithNamedObjectPassedParameter(): void
    {
        $inject = new stdClass();
        $inject->id = uniqid();

        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/requiredDep',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requiredDep',
                'pass' => ['dep' => $inject, 'str' => 'two', 'any' => 'one'],
            ],
        ]);
        $controller = $this->factory->create($request);
        $response = $this->factory->invoke($controller);

        $data = json_decode((string)$response->getBody());
        $this->assertNotNull($data);
        $this->assertSame($inject->id, $data->dep->id);
        $this->assertSame('one', $data->any);
        $this->assertSame('two', $data->str);
    }

    /**
     * Test invoke() injecting dependencies that exist in passed params as objects.
     * The accepted types of `params.pass` was never enforced and userland code has
     * creative uses of this previously unspecified behavior.
     */
    public function testCreateWithContainerDependenciesWithObjectRouteParam(): void
    {
        $inject = new stdClass();
        $inject->id = uniqid();

        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/index',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requiredDep',
                'pass' => [$inject],
            ],
        ]);
        $controller = $this->factory->create($request);
        $response = $this->factory->invoke($controller);

        $data = json_decode((string)$response->getBody());
        $this->assertNotNull($data);
        $this->assertEquals($data->dep->id, $inject->id);
    }

    public function testCreateWithNonStringScalarRouteParam(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/required_typed',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requiredTyped',
                'pass' => [1.1, 2, true, ['foo' => 'bar']],
            ],
        ]);
        $controller = $this->factory->create($request);
        $response = $this->factory->invoke($controller);

        $expected = ['one' => 1.1, 'two' => 2, 'three' => true, 'four' => ['foo' => 'bar']];
        $data = json_decode((string)$response->getBody(), true);
        $this->assertSame($expected, $data);
    }

    /**
     * Ensure that a controllers startup process can emit a response
     */
    public function testInvokeInjectParametersRequiredDefined(): void
    {
        $this->container->add(stdClass::class, json_decode('{"key":"value"}'));
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/requiredDep',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requiredDep',
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody());

        $this->assertNotNull($data);
        $this->assertNull($data->any);
        $this->assertNull($data->str);
        $this->assertSame('value', $data->dep->key);
    }

    /**
     * Ensure that a controllers startup process can emit a response
     */
    public function testInvokeInjectParametersRequiredNotDefined(): void
    {
        $this->container->disableAutoWiring();
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/index',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requiredDep',
            ],
        ]);
        $controller = $this->factory->create($request);

        $this->expectException(InvalidParameterException::class);
        $this->expectExceptionMessage(
            'Failed to inject dependency from service container for parameter `dep` with type `stdClass` in action `Dependencies::requiredDep()`',
        );
        $this->factory->invoke($controller);
    }

    /**
     * Test that required class dependencies are auto-wired if they are not explicitly defined.
     */
    public function testInvokeInjectParametersRequiredAutoWired(): void
    {
        $request = new ServerRequest([
            'url' => 'dependencies/reflectionDep',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'reflectionDep',
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody());

        $this->assertNotNull($data);
        $this->assertInstanceOf(stdClass::class, $data->dep);
    }

    /**
     * Test that passed params take precedence over auto-wiring.
     */
    public function testInvokeInjectParametersRequiredAutoWiredPassedParam(): void
    {
        $passed = json_decode('{"key":"passed"}');
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/requiredDep',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requiredDep',
                'pass' => [$passed],
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody());

        $this->assertSame('passed', $data->dep->key);
    }

    public function testInvokeRequestToDtoAttribute(): void
    {
        $request = new ServerRequest([
            'url' => 'dependencies/requestDto',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requestDto',
            ],
            'post' => [
                'title' => 'Map Request',
                'count' => '3',
            ],
            'environment' => [
                'REQUEST_METHOD' => 'POST',
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody(), true);

        $this->assertSame(['title' => 'Map Request', 'count' => '3'], $data);
    }

    public function testInvokeRequestToDtoBodySource(): void
    {
        $request = new ServerRequest([
            'url' => 'dependencies/requestDtoBody',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requestDtoBody',
            ],
            'post' => [
                'title' => 'Body Data',
            ],
            'query' => [
                'ignored' => 'query param',
            ],
            'environment' => [
                'REQUEST_METHOD' => 'POST',
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody(), true);

        $this->assertSame(['title' => 'Body Data'], $data);
    }

    public function testInvokeRequestToDtoQuerySource(): void
    {
        $request = new ServerRequest([
            'url' => 'dependencies/requestDtoQuery',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requestDtoQuery',
            ],
            'post' => [
                'ignored' => 'post data',
            ],
            'query' => [
                'search' => 'query value',
            ],
            'environment' => [
                'REQUEST_METHOD' => 'POST',
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody(), true);

        $this->assertSame(['search' => 'query value'], $data);
    }

    public function testInvokeRequestToDtoRequestSource(): void
    {
        $request = new ServerRequest([
            'url' => 'dependencies/requestDtoRequest',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requestDtoRequest',
            ],
            'post' => [
                'title' => 'Post Title',
            ],
            'query' => [
                'page' => '2',
            ],
            'environment' => [
                'REQUEST_METHOD' => 'POST',
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody(), true);

        $this->assertSame(['page' => '2', 'title' => 'Post Title'], $data);
    }

    public function testInvokeInjectParametersRequiredMissingUntyped(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/requiredParam',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requiredParam',
            ],
        ]);
        $controller = $this->factory->create($request);

        $this->expectException(InvalidParameterException::class);
        $this->expectExceptionMessage('Missing passed parameter for `one` in action `Dependencies::requiredParam()`');
        $this->factory->invoke($controller);
    }

    public function testInvokeInjectParametersRequiredUntyped(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/requiredParam',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requiredParam',
                'pass' => ['one'],
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody());

        $this->assertNotNull($data);
        $this->assertSame('one', $data->one);
    }

    public function testInvokeInjectParametersRequiredWithPassedParameters(): void
    {
        $this->container->add(stdClass::class, json_decode('{"key":"value"}'));
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/requiredDep',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requiredDep',
                'pass' => ['one', 'two'],
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody());

        $this->assertNotNull($data);
        $this->assertSame('one', $data->any);
        $this->assertSame('two', $data->str);
        $this->assertSame('value', $data->dep->key);
    }

    /**
     * Test that routing parameters are passed into variadic controller functions
     */
    public function testInvokeInjectPassedParametersVariadic(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/variadic',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'variadic',
                'pass' => ['one', 'two'],
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody());

        $this->assertNotNull($data);
        $this->assertSame(['one', 'two'], $data->args);
    }

    /**
     * Test that routing parameters are passed into controller action using spread operator
     */
    public function testInvokeInjectPassedParametersSpread(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/spread',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'spread',
                'pass' => ['one', 'two'],
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody());

        $this->assertNotNull($data);
        $this->assertSame(['one', 'two'], $data->args);
    }

    /**
     * Test that routing parameters are passed into controller action using spread operator
     */
    public function testInvokeInjectPassedParametersSpreadNoParams(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/spread',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'spread',
                'pass' => [],
            ],
        ]);
        $controller = $this->factory->create($request);
        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody());

        $this->assertNotNull($data);
        $this->assertSame([], $data->args);
    }

    /**
     * Test that default parameters work for controller methods
     */
    public function testInvokeOptionalStringParam(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/optionalString',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'optionalString',
            ],
        ]);
        $controller = $this->factory->create($request);

        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody());

        $this->assertNotNull($data);
        $this->assertSame('default val', $data->str);
    }

    /**
     * Test that required strings a default value.
     */
    public function testInvokeRequiredStringParam(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/requiredString',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requiredString',
            ],
        ]);
        $controller = $this->factory->create($request);

        $this->expectException(InvalidParameterException::class);
        $this->expectExceptionMessage('Missing passed parameter for `str` in action `Dependencies::requiredString()`');
        $this->factory->invoke($controller);
    }

    /**
     * Test that coercing string to float, int and bool params
     */
    public function testInvokePassedParametersCoercion(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/requiredTyped',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requiredTyped',
                'pass' => ['1.0', '2', '0', '8,9'],
            ],
        ]);
        $controller = $this->factory->create($request);

        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody(), true);
        $this->assertSame(['one' => 1.0, 'two' => 2, 'three' => false, 'four' => ['8', '9']], $data);

        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/requiredTyped',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requiredTyped',
                'pass' => ['1.0', '0', '0', ''],
            ],
        ]);
        $controller = $this->factory->create($request);

        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody(), true);
        $this->assertSame(['one' => 1.0, 'two' => 0, 'three' => false, 'four' => []], $data);

        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/requiredTyped',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requiredTyped',
                'pass' => ['1.0', '-1', '0', ''],
            ],
        ]);
        $controller = $this->factory->create($request);

        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody(), true);
        $this->assertSame(['one' => 1.0, 'two' => -1, 'three' => false, 'four' => []], $data);
    }

    /**
     * Test that default values work for typed parameters
     */
    public function testInvokeOptionalTypedParam(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/optionalTyped',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'optionalTyped',
                'pass' => ['1.0'],
            ],
        ]);
        $controller = $this->factory->create($request);

        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody(), true);

        $this->assertSame(['one' => 1.0, 'two' => 2, 'three' => true], $data);
    }

    /**
     * Test using invalid value for supported type
     */
    public function testInvokePassedParametersUnsupportedFloatCoercion(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/requiredTyped',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requiredTyped',
                'pass' => ['true', '2', '1'],
            ],
        ]);
        $controller = $this->factory->create($request);

        $this->expectException(InvalidParameterException::class);
        $this->expectExceptionMessage('Unable to coerce `true` to `float` for `one` in action `Dependencies::requiredTyped()`');
        $this->factory->invoke($controller);
    }

    /**
     * Test using invalid value for supported type
     */
    public function testInvokePassedParametersUnsupportedIntCoercion(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/requiredTyped',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requiredTyped',
                'pass' => ['1', '2.0', '1'],
            ],
        ]);
        $controller = $this->factory->create($request);

        $this->expectException(InvalidParameterException::class);
        $this->expectExceptionMessage('Unable to coerce `2.0` to `int` for `two` in action `Dependencies::requiredTyped()`');
        $this->factory->invoke($controller);
    }

    /**
     * Test using invalid value for supported type
     */
    public function testInvokePassedParametersUnsupportedBoolCoercion(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/requiredTyped',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'requiredTyped',
                'pass' => ['1', '1', 'true'],
            ],
        ]);
        $controller = $this->factory->create($request);

        $this->expectException(InvalidParameterException::class);
        $this->expectExceptionMessage('Unable to coerce `true` to `bool` for `three` in action `Dependencies::requiredTyped()`');
        $this->factory->invoke($controller);
    }

    /**
     * Test using an unsupported type.
     */
    public function testInvokePassedParamUnsupportedType(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/unsupportedTyped',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'unsupportedTyped',
                'pass' => ['test'],
            ],
        ]);
        $controller = $this->factory->create($request);

        $this->expectException(InvalidParameterException::class);
        $this->expectExceptionMessage('Unable to coerce `test` to `iterable` for `one` in action `Dependencies::unsupportedTyped()`');
        $this->factory->invoke($controller);
    }

    /**
     * Test using an unsupported reflection type.
     */
    public function testInvokePassedParamUnsupportedReflectionType(): void
    {
        $request = new ServerRequest([
            'url' => 'test_plugin_three/dependencies/unsupportedTypedUnion',
            'params' => [
                'plugin' => null,
                'controller' => 'Dependencies',
                'action' => 'typedUnion',
                'pass' => ['1'],
            ],
        ]);
        $controller = $this->factory->create($request);

        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody(), true);

        $this->assertSame(['one' => '1'], $data);
    }

    /**
     * Test that default values work for typed parameters
     */
    public function testInvokeComponentFromContainer(): void
    {
        $this->container
            ->add(
                FlashComponent::class,
                fn(ComponentRegistry $registry, array $config): FlashComponent => new FlashComponent(
                    $registry,
                    $config,
                ),
            )
            ->addArgument(ComponentRegistry::class)
            ->addArgument(['key' => 'customFlash']);

        $request = new ServerRequest([
            'url' => 'test_plugin_three/component-test/flash',
            'params' => [
                'plugin' => null,
                'controller' => 'ComponentTest',
                'action' => 'flash',
                'pass' => [],
            ],
        ]);
        $controller = $this->factory->create($request);

        $result = $this->factory->invoke($controller);
        $data = json_decode((string)$result->getBody(), true);

        $this->assertSame(['flashKey' => 'customFlash'], $data);
    }

    public function testMiddleware(): void
    {
        $request = new ServerRequest([
            'url' => 'posts',
            'params' => [
                'controller' => 'Posts',
                'action' => 'index',
                'pass' => [],
            ],
        ]);
        $controller = $this->factory->create($request);
        $this->factory->invoke($controller);

        $request = $controller->getRequest();
        $this->assertTrue($request->getAttribute('for-all'));
        $this->assertTrue($request->getAttribute('index-only'));
        $this->assertNull($request->getAttribute('all-except-index'));

        $request = new ServerRequest([
            'url' => 'posts/get',
            'params' => [
                'controller' => 'Posts',
                'action' => 'get',
                'pass' => [],
            ],
        ]);
        $controller = $this->factory->create($request);
        $this->factory->invoke($controller);

        $request = $controller->getRequest();
        $this->assertTrue($request->getAttribute('for-all'));
        $this->assertNull($request->getAttribute('index-only'));
        $this->assertTrue($request->getAttribute('all-except-index'));
    }
}
