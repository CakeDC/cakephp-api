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

namespace CakeDC\Api\Test\TestCase\Rbac;

use Cake\Cache\Cache;
use CakeDC\Api\Rbac\ApiRbac;
use CakeDC\Api\Rbac\CachedApiRbac;
use CakeDC\Api\Service\ServiceRegistry;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Unit tests for the cached permissions-map based RBAC.
 */
class CachedApiRbacTest extends TestCase
{
    use ConfigTrait;

    protected function setUp(): void
    {
        parent::setUp();
        if (Cache::getConfig('_cakedc_api_auth_') === null) {
            Cache::setConfig('_cakedc_api_auth_', ['engine' => 'Array']);
        }
        Cache::clear('_cakedc_api_auth_');
    }

    protected function tearDown(): void
    {
        Cache::clear('_cakedc_api_auth_');
        ServiceRegistry::getServiceLocator()->clear();
        parent::tearDown();
    }

    /**
     * Build a service with a resolved action and attach it to the request.
     */
    protected function buildRbac(array $permissions): array
    {
        ServiceRegistry::getServiceLocator()->clear();
        $this->_initializeRequest([
            'params' => ['service' => 'articles'],
        ], 'GET');
        $service = ServiceRegistry::getServiceLocator()->get('articles', [
            'version' => null,
            'service' => 'articles',
            'request' => $this->request,
            'response' => $this->response,
            'baseUrl' => '/articles',
        ]);
        $service->dispatchPrepareAction();

        $this->request = $this->request->withAttribute('service', $service);

        $rbac = new CachedApiRbac([
            'api_permissions' => $permissions,
            'role_field' => 'role',
            'default_role' => 'user',
        ]);

        return [$rbac, $this->request];
    }

    public function testBuildPermissionsMapRoleServiceKeys(): void
    {
        $rbac = new CachedApiRbac([
            'api_permissions' => [
                ['role' => 'user', 'service' => 'articles', 'action' => 'index'],
                ['role' => 'admin', 'service' => '*', 'action' => '*'],
            ],
        ]);
        $map = $rbac->buildPermissionsMap();
        $this->assertArrayHasKey('user', $map);
        $this->assertArrayHasKey('articles', $map['user']);
        $this->assertArrayHasKey('admin', $map);
        $this->assertArrayHasKey('*', $map['admin']);
        $this->assertCount(1, $map['user']['articles']);
    }

    public function testBuildPermissionsMapServiceArray(): void
    {
        $rbac = new CachedApiRbac([
            'api_permissions' => [
                ['role' => 'user', 'service' => ['articles', 'posts'], 'action' => 'index'],
            ],
        ]);
        $map = $rbac->buildPermissionsMap();
        $this->assertArrayHasKey('articles', $map['user']);
        $this->assertArrayHasKey('posts', $map['user']);
    }

    public function testBuildPermissionsMapNoRoleDefaultsToWildcard(): void
    {
        $rbac = new CachedApiRbac([
            'api_permissions' => [
                ['service' => 'articles', 'action' => 'index'],
            ],
        ]);
        $map = $rbac->buildPermissionsMap();
        $this->assertArrayHasKey('*', $map);
        $this->assertArrayHasKey('articles', $map['*']);
    }

    public function testBuildPermissionsMapNoService(): void
    {
        $rbac = new CachedApiRbac([
            'api_permissions' => [
                ['role' => 'user', 'action' => 'index'],
            ],
        ]);
        $map = $rbac->buildPermissionsMap();
        // ApiRbac refuses a rule without a service for every request, so every request has to find it
        $this->assertArrayHasKey(0, $map['*']['_']);
    }

    public function testCheckPermissionsMatchingRoleAllows(): void
    {
        [$rbac, $request] = $this->buildRbac([
            ['role' => 'user', 'service' => 'articles', 'action' => 'index'],
        ]);
        $this->assertTrue($rbac->checkPermissions(['role' => 'user', 'id' => 1], $request));
    }

    public function testCheckPermissionsWrongRoleDenies(): void
    {
        [$rbac, $request] = $this->buildRbac([
            ['role' => 'admin', 'service' => 'articles', 'action' => 'index'],
        ]);
        $this->assertFalse($rbac->checkPermissions(['role' => 'user', 'id' => 1], $request));
    }

    public function testCheckPermissionsWildcardServiceAllows(): void
    {
        [$rbac, $request] = $this->buildRbac([
            ['role' => 'user', 'service' => '*', 'action' => 'index'],
        ]);
        $this->assertTrue($rbac->checkPermissions(['role' => 'user', 'id' => 1], $request));
    }

    public function testCheckPermissionsWildcardRoleAllows(): void
    {
        [$rbac, $request] = $this->buildRbac([
            ['role' => '*', 'service' => 'articles', 'action' => 'index'],
        ]);
        $this->assertTrue($rbac->checkPermissions(['role' => 'user', 'id' => 1], $request));
    }

    public function testCheckPermissionsWithoutServiceAttributeDenies(): void
    {
        $rbac = new CachedApiRbac([
            'api_permissions' => [
                ['role' => 'user', 'service' => 'articles', 'action' => 'index'],
            ],
        ]);
        $this->_initializeRequest([
            'params' => ['service' => 'articles'],
        ], 'GET');
        $this->assertFalse($rbac->checkPermissions(['role' => 'user', 'id' => 1], $this->request));
    }

    public function testCheckPermissionsUsesCachedMap(): void
    {
        [, $request] = $this->buildRbac([
            ['role' => 'user', 'service' => 'articles', 'action' => 'index'],
        ]);
        // second instance reads the permissions map from the cache engine
        $cached = new CachedApiRbac([
            'api_permissions' => [
                ['role' => 'user', 'service' => 'articles', 'action' => 'index'],
            ],
        ]);
        $this->assertTrue($cached->checkPermissions(['role' => 'user', 'id' => 1], $request));
    }

    public function testFileCacheEnginePersistsMap(): void
    {
        Cache::drop('_cakedc_api_auth_');
        Cache::setConfig('_cakedc_api_auth_', [
            'engine' => 'File',
            'path' => TMP . 'cache' . DS . 'rbac_file',
            'serialize' => true,
            'duration' => '+1 day',
        ]);
        Cache::clear('_cakedc_api_auth_');

        $permissions = [
            ['role' => 'user', 'service' => 'articles', 'action' => 'index'],
        ];
        $rbac = new CachedApiRbac([
            'api_permissions' => $permissions,
            'role_field' => 'role',
            'default_role' => 'user',
        ]);
        $map = $rbac->buildPermissionsMap();
        $this->assertArrayHasKey('user', $map);

        $cached = Cache::read(CachedApiRbac::cacheKey($permissions), '_cakedc_api_auth_');
        $this->assertSame($map, $cached);

        Cache::drop('_cakedc_api_auth_');
        Cache::setConfig('_cakedc_api_auth_', ['engine' => 'Array']);
        Cache::clear('_cakedc_api_auth_');
    }

    /**
     * Rule lists where the order of rules for different roles or services decides the result.
     *
     * @return array<string, array>
     */
    public static function orderedRulesProvider(): array
    {
        $deny = ['action' => '*', 'method' => '*', 'allowed' => false];
        $allow = ['action' => '*', 'method' => '*', 'allowed' => true];

        return [
            'any role denied before own role allowed' => [[
                ['role' => '*', 'service' => 'articles'] + $deny,
                ['role' => 'user', 'service' => 'articles'] + $allow,
            ]],
            'own role allowed before any role denied' => [[
                ['role' => 'user', 'service' => 'articles'] + $allow,
                ['role' => '*', 'service' => 'articles'] + $deny,
            ]],
            'any service denied before own service allowed' => [[
                ['role' => 'user', 'service' => '*'] + $deny,
                ['role' => 'user', 'service' => 'articles'] + $allow,
            ]],
            'rule without a service denied before own service allowed' => [[
                ['role' => 'user'] + $deny,
                ['role' => 'user', 'service' => 'articles'] + $allow,
            ]],
            'role list denied before own role allowed' => [[
                ['role' => ['admin', 'user'], 'service' => ['authors', 'articles']] + $deny,
                ['role' => 'user', 'service' => 'articles'] + $allow,
            ]],
            'camelized service name allowed' => [[
                ['role' => 'user', 'service' => 'Articles'] + $allow,
            ]],
            'camelized service name denied before own service allowed' => [[
                ['role' => 'user', 'service' => 'Articles'] + $deny,
                ['role' => 'user', 'service' => 'articles'] + $allow,
            ]],
        ];
    }

    /**
     * The cached map gives the same result as ApiRbac, which checks the rules in order.
     */
    #[DataProvider('orderedRulesProvider')]
    public function testSameResultAsApiRbac(array $permissions): void
    {
        [$cached, $request] = $this->buildRbac($permissions);
        $plain = new ApiRbac(['api_permissions' => $permissions, 'role_field' => 'role', 'default_role' => 'user']);
        $user = ['role' => 'user', 'id' => 1];

        $this->assertSame($plain->checkPermissions($user, $request), $cached->checkPermissions($user, $request));
    }

    public function testChangedRuleOptionsTakeEffectWithAFileCache(): void
    {
        $rule = ['role' => '*', 'service' => 'articles', 'action' => '*', 'method' => '*'];
        $this->withFileCache(function () use ($rule): void {
            $this->buildRbac([$rule + ['allowed' => new OptionRule(['allow' => true])]]);
            [$rbac, $request] = $this->buildRbac([$rule + ['allowed' => new OptionRule(['allow' => false])]]);

            $this->assertFalse($rbac->checkPermissions(['role' => 'user', 'id' => 1], $request));
        });
    }

    public function testClosuresWorkWithAFileCache(): void
    {
        $rules = [
            ['role' => '*', 'service' => 'articles', 'action' => '*', 'method' => '*', 'allowed' => fn(): bool => true],
        ];
        $this->withFileCache(function () use ($rules): void {
            $this->buildRbac($rules);
            [$rbac, $request] = $this->buildRbac($rules);

            $this->assertTrue($rbac->checkPermissions(['role' => 'user', 'id' => 1], $request));
        });
    }

    public function testCacheKeyOfNamesThatAreNotUtf8(): void
    {
        $rule = ['service' => '*', 'action' => '*', 'allowed' => true];
        $keys = [
            CachedApiRbac::cacheKey([['role' => "\xff"] + $rule]),
            CachedApiRbac::cacheKey([['role' => "\xfe"] + $rule]),
            CachedApiRbac::cacheKey([]),
        ];

        $this->assertCount(3, array_unique($keys));
    }

    public function testSetPermissionsReplacesTheRules(): void
    {
        $rule = ['role' => '*', 'service' => 'articles', 'action' => '*', 'method' => '*'];
        [$rbac, $request] = $this->buildRbac([$rule + ['allowed' => true]]);
        $rbac->setPermissions([$rule + ['allowed' => false]]);

        $this->assertFalse($rbac->checkPermissions(['role' => 'user', 'id' => 1], $request));
    }

    /**
     * Runs a test with a File cache that serializes as the `_cakedc_api_auth_` engine.
     */
    protected function withFileCache(callable $test): void
    {
        Cache::drop('_cakedc_api_auth_');
        Cache::setConfig('_cakedc_api_auth_', [
            'engine' => 'File',
            'path' => TMP . 'cache' . DS . 'rbac_file',
            'serialize' => true,
        ]);
        try {
            Cache::clear('_cakedc_api_auth_');
            $test();
        } finally {
            Cache::clear('_cakedc_api_auth_');
            Cache::drop('_cakedc_api_auth_');
            Cache::setConfig('_cakedc_api_auth_', ['engine' => 'Array']);
        }
    }

    public function testRulesKeepTheirPositionInTheMap(): void
    {
        [$rbac] = $this->buildRbac([
            ['role' => '*', 'service' => 'articles', 'action' => '*', 'allowed' => false],
            ['role' => 'user', 'service' => 'articles', 'action' => '*', 'allowed' => true],
        ]);
        $map = $rbac->buildPermissionsMap();

        $this->assertSame([0], array_keys($map['*']['articles']));
        $this->assertSame([1], array_keys($map['user']['articles']));
    }
}
