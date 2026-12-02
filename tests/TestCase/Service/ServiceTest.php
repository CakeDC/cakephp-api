<?php
declare(strict_types=1);

/**
 * Copyright 2016 - 2026, Cake Development Corporation (https://cakedc.com)
 *
 * Licensed under The MIT License
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright 2016 - 2026, Cake Development Corporation (https://cakedc.com)
 * @license MIT License (https://www.opensource.org/licenses/mit-license.php)
 */

namespace CakeDC\Api\Test\App\Service;

use Cake\Controller\Exception\InvalidParameterException;
use Cake\Core\Configure;
use Cake\Core\Container;
use Cake\Http\ServerRequest;
use Cake\Routing\Exception\MissingRouteException;
use CakeDC\Api\Service\Action\DummyAction;
use CakeDC\Api\Service\ConfigReader;
use CakeDC\Api\Service\Exception\MissingActionException;
use CakeDC\Api\Service\ExtensionRegistry;
use CakeDC\Api\Service\FallbackService;
use CakeDC\Api\Service\RequestParser\FormParser;
use CakeDC\Api\Service\Service;
use CakeDC\Api\Service\ServiceRegistry;
use CakeDC\Api\Test\App\DI\Service\TestService;
use CakeDC\Api\Test\App\Service\Action\ArticlesTagAction;
use CakeDC\Api\Test\App\Service\Action\ArticlesUntagAction;
use CakeDC\Api\Test\App\Service\Action\Author\IndexAction;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\TestCase;
use ReflectionClass;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;

class ServiceTest extends TestCase
{
    use ConfigTrait;

    /**
     * @var \CakeDC\Api\Service\FallbackService|mixed
     */
    public $Service;

    public $request;

    public $response;

    /**
     * @var \Cake\Core\Container
     */
    protected $container;

    /**
     * Setup
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->container = new Container();
    }

    /**
     * tearDown method
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ServiceRegistry::getServiceLocator()->clear();
        parent::tearDown();
    }

    /**
     * Test construct
     *
     * @return void
     * expectedException \CakeDC\Api\Service\Exception\MissingAdapterException
     */
    public function testConstructWithoutAdapter(): void
    {
        $this->_initializeRequest();
        $this->Service = new FallbackService([
            'service' => 'authors',
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/authors',
        ]);
        $this->assertInstanceOf(FallbackService::class, $this->Service);
    }

    /**
     * Test construct
     *
     * @return void
     */
    public function testConstructWithRendererAsParameter(): void
    {
        $this->_initializeRequest();
        $this->Service = new FallbackService([
            'service' => 'authors',
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/authors',
            'rendererClass' => 'CakeDC/Api.Raw',
        ]);
        $this->assertInstanceOf(FallbackService::class, $this->Service);
    }

    /**
     * Test load value method
     *
     * @return void
     */
    public function testActionNotFound(): void
    {
        $this->expectException(MissingRouteException::class);
        $this->_initializeRequest([
            'params' => [
                'service' => 'authors',
            ],
        ], 'DELETE');
        $service = $this->request->getParam('service');
        $options = [
            'version' => null,
            'service' => $service,
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/authors',
        ];
        $Service = ServiceRegistry::getServiceLocator()->get($service, $options);
        $this->assertTrue($Service instanceof Service);
        $this->assertEquals('authors', $Service->getName());

        $this->assertTextEquals('/authors', $Service->getBaseUrl());
        $Service->buildAction();
    }

    /**
     * Test load value method
     *
     * @return void
     */
    public function testActionInitialize(): void
    {
        $this->_initializeRequest([
            'params' => [
                'service' => 'authors',
            ],
        ]);
        $service = $this->request->getParam('service');
        $options = [
            'version' => null,
            'service' => $service,
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/authors',
        ];
        $Service = ServiceRegistry::getServiceLocator()->get($service, $options);
        $this->assertTrue($Service instanceof Service);
        $this->assertEquals('authors', $Service->getName());

        $this->assertTextEquals('/authors', $Service->getBaseUrl());
        $action = $Service->buildAction();
        $this->assertEquals('authors', $action->getService()->getName());
        $this->assertEquals('authors', $action->getTable()->getTable());
    }

    /**
     * Test nested action generation.
     *
     * @return void
     */
    public function testNestedActionInitialize(): void
    {
        $this->_initializeRequest([
            'params' => [
                'service' => 'authors',
                'pass' => [
                    '1',
                    'articles',
                ],
            ],
        ]);
        $service = $this->request->getParam('service');
        $options = [
            'version' => null,
            'service' => $service,
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/authors/1/articles',
        ];
        $Service = ServiceRegistry::getServiceLocator()->get($service, $options);
        $this->assertTrue($Service instanceof Service);
        $this->assertTextEquals('/authors/1/articles', $Service->getBaseUrl());
        $action = $Service->buildAction();
        $this->assertEquals('1', $action->getParentId());
        $this->assertEquals('author_id', $action->getParentIdName());
        $this->assertEquals('articles', $action->getService()->getName());
        $this->assertEquals('authors', $action->getService()->getParentService()->getName());
        $this->assertEquals('articles', $action->getTable()->getTable());
    }

    /**
     * Test nested action generation.
     *
     * @return void
     */
    public function testInitializeActionStoredAsExistsClass(): void
    {
        $this->_initializeRequest([
            'params' => [
                'service' => 'articles',
                'pass' => [
                    'tag',
                    '1',
                ],
                'post' => [
                    'tag_id' => 1,
                ],
            ],
        ], 'PUT');
        $service = $this->request->getParam('service');
        $options = [
            'version' => null,
            'service' => $service,
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/articles/tag/1',
        ];
        $Service = ServiceRegistry::getServiceLocator()->get($service, $options);
        $this->assertTrue($Service instanceof Service);
        $this->assertTextEquals('/articles/tag/1', $Service->getBaseUrl());
        $action = $Service->buildAction();
        $this->assertEquals(ArticlesTagAction::class, $action::class);
    }

    /**
     * Test nested action generation.
     *
     * @return void
     */
    public function testInitializeActionByServiceConfigMap(): void
    {
        $actionClass = IndexAction::class;
        $this->_addSettingByPath('Service.authors.options', [
            'classMap' => [
                'index' => $actionClass,
            ],
        ]);
        $config = require CONFIG . 'api.php';
        Configure::write($config);
        $this->_initializeRequest([
            'params' => [
                'service' => 'authors',
                'pass' => [],
            ],
        ], 'GET');
        $service = $this->request->getParam('service');
        $version = null;
        $options = [
            'version' => $version,
            'service' => $service,
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/authors',
        ];
        $options += (new ConfigReader())->serviceOptions($service, $version);
        $Service = ServiceRegistry::getServiceLocator()->get($service, $options);
        $this->assertTrue($Service instanceof Service);
        $this->assertTextEquals('/authors', $Service->getBaseUrl());
        $action = $Service->buildAction();
        $this->assertEquals($actionClass, $action::class);
        $this->assertTextEquals('custom action applied', $action->process());
    }

    /**
     * Test load value method
     *
     * @return void
     */
    public function testActionInitializeContainer(): void
    {
        $this->_initializeRequest([
            'params' => [
                'service' => 'articles',
            ],
        ]);
        $testService = new TestService();

        $this->container->add(stdClass::class, json_decode('{"key":"value"}'));
        $this->container->add(ServerRequest::class, $this->request);
        $this->container->add(TestService::class, $testService);

        $service = $this->request->getParam('service');
        $options = [
            'version' => null,
            'service' => $service,
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/articles/data',
            'className' => ArticlesService::class,
            'container' => $this->container,
        ];

        $Service = ServiceRegistry::getServiceLocator()->get($service, $options);
        $this->assertTrue($Service instanceof Service);
        $this->assertEquals('articles', $Service->getName());

        $this->assertTextEquals('/articles/data', $Service->getBaseUrl());
        $action = $Service->buildAction();
        $this->assertEquals('articles', $action->getService()->getName());
        $this->assertEquals('articles', $action->getTable()->getTable());
        $this->assertSame($action->getTestService(), $testService);
        $this->assertSame($action->getTestService(), $this->container->get(TestService::class));
    }

    /**
     * Builds a fallback service for the given url and method.
     */
    private function buildService(string $baseUrl = '/articles', string $method = 'GET', array $options = []): Service
    {
        $this->_initializeRequest(['params' => ['service' => 'articles']], $method);
        // the test ArticlesService reads this dependency when a container is set
        $this->container->add(TestService::class, new TestService());

        return ServiceRegistry::getServiceLocator()->get('articles', $options + [
            'version' => null,
            'service' => 'articles',
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => $baseUrl,
        ]);
    }

    /**
     * Returns the [method, template] pairs of the service routes.
     */
    private function routeMap(Service $service): array
    {
        $map = [];
        foreach ($service->routes() as $route) {
            $map[$route->getName()] = [(array)($route->defaults['_method'] ?? []), $route->template];
        }

        return $map;
    }

    /**
     * Test setParser replaces the parser and returns the service.
     */
    public function testSetParser(): void
    {
        $service = $this->buildService();
        $parser = new FormParser($service);
        $this->assertNotSame($parser, $service->getParser());
        $this->assertSame($service, $service->setParser($parser));
        $this->assertSame($parser, $service->getParser());
    }

    /**
     * Test addAction defines a route whose action class is resolved by convention.
     */
    public function testAddAction(): void
    {
        $service = $this->buildService('/articles/remove-tag/1');
        $classMap = $service->getActionsClassMap();
        $service->addAction('untag', ['method' => ['GET'], 'path' => 'remove-tag/{id}']);

        $this->assertSame($classMap, $service->getActionsClassMap());
        $routes = $this->routeMap($service);
        $this->assertSame([['GET'], '/articles/remove-tag/{id}'], $routes['articles:untag']);
        $this->assertArrayNotHasKey('articles:untag_cors', $routes);

        $action = $service->buildAction();
        $this->assertInstanceOf(ArticlesUntagAction::class, $action);
        $this->assertSame('untag', $action->getName());
    }

    /**
     * Test addAction defaults the path to the action name.
     */
    public function testAddActionDefaultsPathToActionName(): void
    {
        $service = $this->buildService();
        $service->addAction('untag', ['method' => ['POST']]);
        $this->assertSame([['POST'], '/articles/untag'], $this->routeMap($service)['articles:untag']);
    }

    /**
     * Test addAction with mapCors registers an OPTIONS route that is served by DummyAction, like mapAction does.
     */
    public function testAddActionWithMapCors(): void
    {
        $service = $this->buildService('/articles/remove-tag/1', 'OPTIONS');
        $service->addAction('untag', ['method' => ['GET'], 'path' => 'remove-tag/{id}', 'mapCors' => true]);

        $routes = $this->routeMap($service);
        $this->assertSame([['GET'], '/articles/remove-tag/{id}'], $routes['articles:untag']);
        $this->assertSame([['OPTIONS'], '/articles/remove-tag/{id}'], $routes['articles:untag_cors']);

        $action = $service->buildAction();
        $this->assertInstanceOf(DummyAction::class, $action);
        $this->assertSame('untag_cors', $action->getName());
    }

    /**
     * Test an action route defined without a class and without a convention class is reported as missing.
     */
    public function testAddActionWithoutConventionClass(): void
    {
        $service = $this->buildService('/articles/stats');
        $service->addAction('stats', ['method' => ['GET']]);
        $this->expectException(MissingActionException::class);
        $this->expectExceptionMessage('CakeDC\Api\Test\App\Service\Action\ArticlesStatsAction');
        $service->buildAction();
    }

    /**
     * Test resource options are stored and merged into the router default options.
     */
    public function testResourceOptions(): void
    {
        $service = $this->buildService();
        $this->assertSame([], $service->getResourceOptions());
        $this->assertSame($service, $service->setResourceOptions(['only' => ['index', 'view']]));
        $this->assertSame(['only' => ['index', 'view']], $service->getResourceOptions());

        $options = $service->routerDefaultOptions();
        $this->assertSame(['index', 'view'], $options['only']);
        $this->assertArrayHasKey('map', $options);

        $routes = $this->routeMap($service);
        $this->assertArrayHasKey('articles:index', $routes);
        $this->assertArrayHasKey('articles:view', $routes);
        $this->assertArrayNotHasKey('articles:add', $routes);
        $this->assertArrayNotHasKey('articles:delete', $routes);
    }

    /**
     * Test the extension registry accessors.
     */
    public function testGetExtensions(): void
    {
        $service = $this->buildService();
        $registry = $service->getExtensions();
        $this->assertInstanceOf(ExtensionRegistry::class, $registry);
        $this->assertSame($registry, $service->getExtensions());

        $custom = new ExtensionRegistry($service);
        $this->assertSame($service, $service->setExtensions($custom));
        $this->assertSame($custom, $service->getExtensions());

        // passing null builds a fresh registry
        $service->setExtensions(null);
        $this->assertNotSame($custom, $service->getExtensions());

        // the registry is created lazily when none is set
        (new ReflectionProperty($service, '_extensions'))->setValue($service, null);
        $lazy = $service->getExtensions();
        $this->assertInstanceOf(ExtensionRegistry::class, $lazy);
        $this->assertSame($lazy, $service->getExtensions());
    }

    /**
     * Test the container accessor, and that the request is registered in the container.
     */
    public function testGetContainer(): void
    {
        $this->assertNull($this->buildService()->getContainer());
        ServiceRegistry::getServiceLocator()->clear();

        $service = $this->buildService('/articles', 'GET', ['container' => $this->container]);
        $this->assertSame($this->container, $service->getContainer());
        $this->assertSame($this->request, $this->container->get(ServerRequest::class));
    }

    /**
     * Calls the protected coerceStringToType() for a parameter declared with the given type.
     */
    private function coerce(Service $service, string $argument, callable $signature): mixed
    {
        $type = (new ReflectionFunction($signature(...)))->getParameters()[0]->getType();
        $this->assertInstanceOf(ReflectionNamedType::class, $type);

        return (new ReflectionMethod($service, 'coerceStringToType'))->invoke($service, $argument, $type);
    }

    /**
     * Test coercion of string route arguments to each supported type, and null for invalid input.
     */
    public function testCoerceStringToType(): void
    {
        $service = $this->buildService();
        $string = fn(string $value): null => null;
        $float = fn(float $value): null => null;
        $int = fn(int $value): null => null;
        $bool = fn(bool $value): null => null;
        $array = fn(array $value): null => null;
        $object = fn(object $value): null => null;

        $this->assertSame('abc', $this->coerce($service, 'abc', $string));
        $this->assertSame('', $this->coerce($service, '', $string));

        $this->assertSame(1.5, $this->coerce($service, '1.5', $float));
        $this->assertSame(2.0, $this->coerce($service, '2', $float));
        $this->assertSame(100.0, $this->coerce($service, '1e2', $float));
        $this->assertNull($this->coerce($service, 'abc', $float));
        $this->assertNull($this->coerce($service, '', $float));

        $this->assertSame(42, $this->coerce($service, '42', $int));
        $this->assertSame(-7, $this->coerce($service, '-7', $int));
        $this->assertNull($this->coerce($service, '1.5', $int));
        $this->assertNull($this->coerce($service, 'abc', $int));
        $this->assertNull($this->coerce($service, '', $int));

        $this->assertTrue($this->coerce($service, '1', $bool));
        $this->assertFalse($this->coerce($service, '0', $bool));
        $this->assertNull($this->coerce($service, 'true', $bool));
        $this->assertNull($this->coerce($service, '', $bool));

        $this->assertSame([], $this->coerce($service, '', $array));
        $this->assertSame(['a'], $this->coerce($service, 'a', $array));
        $this->assertSame(['a', 'b', 'c'], $this->coerce($service, 'a,b,c', $array));

        // unsupported types cannot be coerced
        $this->assertNull($this->coerce($service, 'abc', $object));
    }

    /**
     * Calls the protected getActionArgs() for the constructor of the given object.
     */
    private function actionArgs(Service $service, object $action, array $passed): array
    {
        return (new ReflectionMethod($service, 'getActionArgs'))
            ->invoke($service, new ReflectionClass($action), $passed, 'view');
    }

    /**
     * Test constructor arguments are resolved from the container, passed params (coerced) and defaults.
     */
    public function testGetActionArgs(): void
    {
        $service = $this->buildService('/articles', 'GET', ['container' => $this->container]);
        $testService = $this->container->get(TestService::class);
        $action = new class ($testService, 1, true) {
            public function __construct(
                public TestService $testService,
                public int $id,
                public bool $flag,
                public string $label = 'none',
                public ?Container $container = null,
            ) {
            }
        };

        $args = $this->actionArgs($service, $action, ['5', '1']);
        $this->assertSame([$testService, 5, true, 'none', null], $args);

        // extra passed params are appended
        $args = $this->actionArgs($service, $action, ['5', '0', 'label', 'extra']);
        $this->assertSame([$testService, 5, false, 'label', null, 'extra'], $args);
    }

    /**
     * Test a passed string that cannot be coerced is rejected.
     */
    public function testGetActionArgsFailedCoercion(): void
    {
        $service = $this->buildService('/articles', 'GET', ['container' => $this->container]);
        $action = new class (1) {
            public function __construct(public int $id)
            {
            }
        };

        $this->expectException(InvalidParameterException::class);
        $this->expectExceptionMessage('Unable to coerce `abc` to `int` for `id` in action `articles::view()`.');
        $this->actionArgs($service, $action, ['abc']);
    }

    /**
     * Test a required scalar parameter without a passed value is rejected.
     */
    public function testGetActionArgsMissingParameter(): void
    {
        $service = $this->buildService('/articles', 'GET', ['container' => $this->container]);
        $action = new class (1) {
            public function __construct(public int $id)
            {
            }
        };

        $this->expectException(InvalidParameterException::class);
        $this->expectExceptionMessage('Missing passed parameter for `id` in action `articles::view()`.');
        $this->actionArgs($service, $action, []);
    }

    /**
     * Test a required class dependency missing from the container is rejected.
     */
    public function testGetActionArgsMissingDependency(): void
    {
        $service = $this->buildService('/articles', 'GET', ['container' => $this->container]);
        $action = new class (new ConfigReader()) {
            public function __construct(public ConfigReader $reader)
            {
            }
        };

        $this->expectException(InvalidParameterException::class);
        $this->expectExceptionMessage(sprintf(
            'Failed to inject dependency from service container for parameter `reader` ' .
            'with type `%s` in action `articles::view()`.',
            ConfigReader::class,
        ));
        $this->actionArgs($service, $action, []);
    }

    /**
     * Test union type declarations are rejected.
     */
    public function testGetActionArgsUnsupportedType(): void
    {
        $service = $this->buildService('/articles', 'GET', ['container' => $this->container]);
        $action = new class (1) {
            public function __construct(public int|string $id)
            {
            }
        };

        $this->expectException(InvalidParameterException::class);
        $this->expectExceptionMessage('Type declaration for `id` in action `articles::view()` is unsupported.');
        $this->actionArgs($service, $action, ['1']);
    }
}
