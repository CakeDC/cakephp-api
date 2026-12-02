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

namespace CakeDC\Api\Test\TestCase\Integration\Service\Action;

use Cake\AttributeResolver\AttributeResolver;
use Cake\Core\Configure;
use CakeDC\Api\Test\App\Service\Action\AttributeScopedCodeAction;
use CakeDC\Api\Test\App\Service\Action\AttributeScopedPlainAction;
use CakeDC\Api\Test\App\Service\Action\AttributeScopedTaggedAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbDeleteAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbOptionsAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbPatchAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbPostAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbPutAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbRepeatedAction;
use CakeDC\Api\Test\App\Service\Action\AttributeVerbRouteAction;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\Test\Settings;
use CakeDC\Api\TestSuite\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Proves every routing attribute end-to-end through the test app:
 * `VerbsService` (HTTP method shortcuts, ApiRoute, repeated attributes) and
 * `ScopedService` (stacked ApiScope path, defaults and patterns).
 */
class AttributeVerbRoutingTest extends IntegrationTestCase
{
    use ConfigTrait;

    protected array $fixtures = [
        'plugin.CakeDC/Api.Attributes',
    ];

    /**
     * Prefix of every ScopedService route: `/base` (parent) + `/v2` + `/extra`.
     */
    protected const string SCOPED = '/scoped/base/v2/extra';

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('App.fullBaseUrl', 'http://example.com');
        if (AttributeResolver::getConfig('default') !== null) {
            AttributeResolver::clear('default');
            AttributeResolver::drop('default');
        }
        AttributeResolver::setConfig('default', [
            'paths' => ['tests/App/Service/*.php', 'tests/App/Service/**/*.php'],
            'cache' => false,
        ]);
        $this->_tokenAccess();
        $this->getDefaultUser(Settings::USER1);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        AttributeResolver::drop('default');
    }

    /**
     * Sends a request and returns the echo payload of a successful attribute action.
     *
     * @param string $url Url below `/api`.
     * @param string $method HTTP method.
     * @param string $class Expected action class.
     * @param string $action Expected action name.
     * @return array
     */
    protected function assertReaches(string $url, string $method, string $class, string $action): array
    {
        $this->sendRequest($url, $method, []);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertSame($class, $result['data']['class']);
        $this->assertSame($action, $result['data']['action']);
        $this->assertSame($method, $result['data']['method']);

        return $result['data']['route'];
    }

    /**
     * Sends a request that no attribute route accepts.
     *
     * JSend reports routing errors with HTTP 200 and the error code in the body,
     * and a known path with an unsupported method is "not found" (404), not 405.
     *
     * @param string $url Url below `/api`.
     * @param string $method HTTP method.
     * @return void
     */
    protected function assertNoRoute(string $url, string $method): void
    {
        $this->sendRequest($url, $method, []);
        $result = $this->getJsonResponse();
        $this->assertError($result, 404);
        $this->assertSame(200, $this->_response->getStatusCode());
        $this->assertStringContainsString('could not be found', $result['message']);
    }

    public function testApiPostReachesAction(): void
    {
        $route = $this->assertReaches('/verbs/create', 'POST', AttributeVerbPostAction::class, 'create');
        $this->assertSame([], $route['pass']);
    }

    public function testApiPutReachesActionWithPlaceholder(): void
    {
        $route = $this->assertReaches('/verbs/5/replace', 'PUT', AttributeVerbPutAction::class, 'replace');
        $this->assertSame('5', $route['id']);
        $this->assertSame(['5'], $route['pass']);
    }

    public function testApiPatchReachesActionWithPlaceholder(): void
    {
        $route = $this->assertReaches('/verbs/7/touch', 'PATCH', AttributeVerbPatchAction::class, 'touch');
        $this->assertSame('7', $route['id']);
    }

    public function testApiDeleteReachesAction(): void
    {
        $this->assertReaches('/verbs/purge', 'DELETE', AttributeVerbDeleteAction::class, 'purge');
    }

    public function testMapCorsAddsPreflightRoute(): void
    {
        $this->sendRequest('/verbs/purge', 'OPTIONS', []);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertNull($result['data']);
    }

    public function testApiOptionsReachesAction(): void
    {
        $this->assertReaches('/verbs/probe', 'OPTIONS', AttributeVerbOptionsAction::class, 'probe');
    }

    public function testApiRouteAcceptsEveryListedMethod(): void
    {
        $this->assertReaches('/verbs/search', 'GET', AttributeVerbRouteAction::class, 'search');
        $this->assertReaches('/verbs/search', 'POST', AttributeVerbRouteAction::class, 'search');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function wrongMethodProvider(): array
    {
        return [
            'GET on ApiPost' => ['/verbs/create', 'GET'],
            'PUT on ApiPost' => ['/verbs/create', 'PUT'],
            'POST on ApiPut' => ['/verbs/5/replace', 'POST'],
            'PUT on ApiPatch' => ['/verbs/5/touch', 'PUT'],
            'GET on ApiDelete' => ['/verbs/purge', 'GET'],
            'GET on ApiOptions' => ['/verbs/probe', 'GET'],
            'DELETE on ApiRoute GET|POST' => ['/verbs/search', 'DELETE'],
            'POST on repeated ApiGet' => ['/verbs/ping', 'POST'],
            'GET on repeated ApiPost' => ['/verbs/pong', 'GET'],
            'GET on scoped ApiPost' => [self::SCOPED . '/plain', 'GET'],
        ];
    }

    #[DataProvider('wrongMethodProvider')]
    public function testWrongMethodIsRefused(string $url, string $method): void
    {
        $this->assertNoRoute($url, $method);
    }

    public function testRepeatedAttributesRegisterEveryRoute(): void
    {
        $this->assertReaches('/verbs/ping', 'GET', AttributeVerbRepeatedAction::class, 'ping');
        $this->assertReaches('/verbs/pong', 'POST', AttributeVerbRepeatedAction::class, 'pong');
        $this->assertReaches('/verbs/stamp', 'PATCH', AttributeVerbRepeatedAction::class, 'stamp');
    }

    public function testEmptyRoutePathFallsBackToActionName(): void
    {
        // `#[ApiRoute(action: 'stamp', path: '/')]` is served at /verbs/stamp, not /verbs
        $this->assertReaches('/verbs/stamp', 'PATCH', AttributeVerbRepeatedAction::class, 'stamp');
        $this->assertNoRoute('/verbs', 'PATCH');
    }

    public function testScopePathPrefixIsApplied(): void
    {
        $this->assertReaches(self::SCOPED . '/plain', 'POST', AttributeScopedPlainAction::class, 'plain');
        $this->assertNoRoute('/scoped/plain', 'POST');
        $this->assertNoRoute('/scoped/v2/extra/plain', 'POST');
        $this->assertNoRoute('/scoped/base/plain', 'POST');
    }

    public function testScopePatternAcceptsMatchingPlaceholder(): void
    {
        $route = $this->assertReaches(self::SCOPED . '/code/abc', 'GET', AttributeScopedCodeAction::class, 'code');
        $this->assertSame('abc', $route['code']);
    }

    public function testScopePatternRejectsNonMatchingPlaceholder(): void
    {
        $this->sendRequest(self::SCOPED . '/code/12345', 'GET', []);
        $result = $this->getJsonResponse();
        $this->assertError($result, 404);
    }

    public function testRoutePatternRejectsNonMatchingPlaceholder(): void
    {
        $route = $this->assertReaches('/verbs/lookup/12', 'GET', AttributeVerbRouteAction::class, 'lookup');
        $this->assertSame('12', $route['code']);

        $this->sendRequest('/verbs/lookup/abc', 'GET', []);
        $result = $this->getJsonResponse();
        $this->assertError($result, 404);
    }

    public function testRoutePatternOverridesScopePattern(): void
    {
        $route = $this->assertReaches(self::SCOPED . '/tagged/12', 'GET', AttributeScopedTaggedAction::class, 'tagged');
        $this->assertSame('12', $route['code']);

        $this->sendRequest(self::SCOPED . '/tagged/abc', 'GET', []);
        $result = $this->getJsonResponse();
        $this->assertError($result, 404);
    }

    public function testScopeDefaultsReachAction(): void
    {
        $route = $this->assertReaches(self::SCOPED . '/plain', 'POST', AttributeScopedPlainAction::class, 'plain');
        // child scope overrides the parent value, parent-only keys are kept
        $this->assertSame('child', $route['tier']);
        $this->assertSame('parent', $route['origin']);
    }

    public function testRouteDefaultsReachAction(): void
    {
        $route = $this->assertReaches('/verbs/lookup/12', 'GET', AttributeVerbRouteAction::class, 'lookup');
        $this->assertSame('on', $route['flag']);
    }

    public function testRoutePassReachesAction(): void
    {
        $route = $this->assertReaches('/verbs/lookup/12', 'GET', AttributeVerbRouteAction::class, 'lookup');
        $this->assertSame(['12'], $route['pass']);
    }
}
