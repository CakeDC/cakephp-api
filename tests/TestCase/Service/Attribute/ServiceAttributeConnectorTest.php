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

namespace CakeDC\Api\Test\TestCase\Service\Attribute;

use Cake\AttributeResolver\AttributeResolver;
use CakeDC\Api\Service\Action\DummyAction;
use CakeDC\Api\Service\Service;
use CakeDC\Api\Service\ServiceRegistry;
use CakeDC\Api\Test\App\Service\Action\AttributeScopedCodeAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbDeleteAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbOptionsAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbPatchAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbPostAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbPutAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbRepeatedAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbRouteAction;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\TestCase;

/**
 * Checks what `ServiceAttributeConnector` registers on a service (actions map,
 * class map, resource options) for every routing attribute of the test app.
 */
class ServiceAttributeConnectorTest extends TestCase
{
    use ConfigTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureResolver();
    }

    protected function tearDown(): void
    {
        ServiceRegistry::getServiceLocator()->clear();
        if (AttributeResolver::getConfig('default') !== null) {
            AttributeResolver::drop('default');
        }
        parent::tearDown();
    }

    protected function configureResolver(): void
    {
        if (AttributeResolver::getConfig('default') !== null) {
            AttributeResolver::clear('default');
            AttributeResolver::drop('default');
        }
        AttributeResolver::setConfig('default', [
            'paths' => ['tests/App/Service/*.php', 'tests/App/Service/**/*.php'],
            'cache' => false,
        ]);
    }

    protected function buildService(string $serviceName): Service
    {
        ServiceRegistry::getServiceLocator()->clear();
        $this->_initializeRequest(['params' => ['service' => $serviceName]], 'GET');

        return ServiceRegistry::getServiceLocator()->get($serviceName, [
            'version' => null,
            'service' => $serviceName,
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/' . $serviceName,
        ]);
    }

    /**
     * Returns the resource map entries built from the service actions map.
     */
    protected function actionMap(Service $service): array
    {
        return $service->routerDefaultOptions()['map'];
    }

    public function testNoOpWithoutResolverConfig(): void
    {
        AttributeResolver::drop('default');

        $service = $this->buildService('verbs');

        $this->assertArrayNotHasKey('create', $service->getActionsClassMap());
        $this->assertArrayNotHasKey('create', $this->actionMap($service));
    }

    public function testHttpShortcutsRegisterMethodPathAndClass(): void
    {
        $service = $this->buildService('verbs');
        $map = $this->actionMap($service);
        $classMap = $service->getActionsClassMap();

        $expected = [
            'create' => ['POST', 'create', AttributeVerbPostAction::class],
            'replace' => ['PUT', '{id}/replace', AttributeVerbPutAction::class],
            'touch' => ['PATCH', '{id}/touch', AttributeVerbPatchAction::class],
            'probe' => ['OPTIONS', 'probe', AttributeVerbOptionsAction::class],
        ];
        foreach ($expected as $action => [$method, $path, $class]) {
            $this->assertSame(
                ['method' => [$method], 'mapCors' => false, 'path' => $path, 'action' => $action],
                $map[$action],
                $action,
            );
            $this->assertSame($class, $classMap[$action], $action);
        }

        // `mapCors: true` is consumed when the map is built
        $this->assertSame(['method' => ['DELETE'], 'path' => 'purge', 'action' => 'purge'], $map['purge']);
        $this->assertSame(AttributeVerbDeleteAction::class, $classMap['purge']);
    }

    public function testApiRouteKeepsMethodList(): void
    {
        $map = $this->actionMap($this->buildService('verbs'));

        $this->assertSame(['GET', 'POST'], $map['search']['method']);
        $this->assertSame('search', $map['search']['path']);
    }

    public function testApiRouteWithStringMethodAndEmptyPath(): void
    {
        $map = $this->actionMap($this->buildService('verbs'));

        // `method: 'PATCH'` becomes a list; an empty path falls back to the action name
        $this->assertSame(['method' => ['PATCH'], 'mapCors' => false, 'path' => 'stamp', 'action' => 'stamp'], $map['stamp']);
    }

    public function testRepeatedAttributesMapOneClassToEveryAction(): void
    {
        $classMap = $this->buildService('verbs')->getActionsClassMap();

        $this->assertSame(AttributeVerbRepeatedAction::class, $classMap['ping']);
        $this->assertSame(AttributeVerbRepeatedAction::class, $classMap['pong']);
        $this->assertSame(AttributeVerbRepeatedAction::class, $classMap['stamp']);
        $this->assertSame(AttributeVerbRouteAction::class, $classMap['search']);
        $this->assertSame(AttributeVerbRouteAction::class, $classMap['lookup']);
    }

    public function testMethodLevelAttributesAreIgnored(): void
    {
        $service = $this->buildService('verbs');
        $classMap = $service->getActionsClassMap();

        // ApiGet on AttributeVerbPostAction::execute() and ApiActions on VerbsService::initialize()
        $this->assertArrayNotHasKey('methodLevel', $classMap);
        $this->assertArrayNotHasKey('plain', $classMap);
        $this->assertArrayNotHasKey('methodLevel', $this->actionMap($service));
    }

    public function testApiScopeOnActionClassIsIgnored(): void
    {
        $map = $this->actionMap($this->buildService('verbs'));

        $this->assertSame('create', $map['create']['path']);
        $this->assertArrayNotHasKey('patterns', $map['create']);
    }

    public function testMapCorsRegistersPreflightEntry(): void
    {
        $service = $this->buildService('verbs');
        $map = $this->actionMap($service);
        $classMap = $service->getActionsClassMap();

        $this->assertSame(['method' => 'OPTIONS', 'path' => 'purge', 'action' => 'purge_cors'], $map['purge_cors']);
        $this->assertSame(DummyAction::class, $classMap['purge_cors']);
        $this->assertArrayNotHasKey('create_cors', $map);
    }

    public function testOptionalRouteParametersArePassedToActionsMap(): void
    {
        $map = $this->actionMap($this->buildService('verbs'));

        $this->assertSame([
            'method' => ['GET'],
            'mapCors' => false,
            'flag' => 'on',
            'path' => 'lookup/{code}',
            'patterns' => ['code' => '[0-9]+'],
            'pass' => ['code'],
            'name' => 'verbsLookupNamed',
            'action' => 'lookup',
        ], $map['lookup']);
    }

    public function testRouteNameIsConnected(): void
    {
        $service = $this->buildService('verbs');
        $names = [];
        foreach ($service->routes() as $route) {
            $names[] = $route->options['_name'] ?? $route->getName();
        }
        $this->assertContains('verbsLookupNamed', $names);
        $this->assertSame(
            '/verbs/lookup/12',
            $service->routeUrl(['_name' => 'verbsLookupNamed', 'code' => '12']),
        );
    }

    public function testServiceWithoutApiResourceKeepsResourceOptions(): void
    {
        $this->assertSame([], $this->buildService('verbs')->getResourceOptions());
        $this->assertSame(
            ['index', 'view', 'featured', 'item'],
            $this->buildService('attributes')->getResourceOptions()['only'],
        );
    }

    public function testScopesStackAcrossRepeatedAttributesAndInheritance(): void
    {
        $service = $this->buildService('scoped');
        $map = $this->actionMap($service);

        // parent `/base`, then the child's `/v2` and `/extra`; child pattern and default win over the parent's
        $this->assertSame([
            'method' => ['GET'],
            'mapCors' => false,
            'tier' => 'child',
            'origin' => 'parent',
            'path' => 'base/v2/extra/code/{code}',
            'patterns' => ['code' => '[a-z]{3}'],
            'action' => 'code',
        ], $map['code']);
        $this->assertSame(AttributeScopedCodeAction::class, $service->getActionsClassMap()['code']);
        $this->assertSame('base/v2/extra/plain', $map['plain']['path']);

        $templates = [];
        foreach ($service->routes() as $route) {
            $templates[] = $route->template;
        }
        $this->assertContains('/scoped/base/v2/extra/code/{code}', $templates);
        $this->assertContains('/scoped/base/v2/extra/plain', $templates);
    }

    public function testRoutePatternsMergeOverScopePatterns(): void
    {
        $map = $this->actionMap($this->buildService('scoped'));

        $this->assertSame(['code' => '[0-9]+'], $map['tagged']['patterns']);
    }

    public function testScopeDefaultsAreMergedIntoRoutes(): void
    {
        $map = $this->actionMap($this->buildService('scoped'));
        $this->assertSame('child', $map['plain']['tier']);
        $this->assertSame('parent', $map['plain']['origin']);
    }
}
