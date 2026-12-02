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

namespace CakeDC\Api\Test\TestCase\Integration;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Utility\Hash;
use CakeDC\Api\Rbac\CachedApiRbac;
use CakeDC\Api\Test\App\CachedApiInitializer;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\Test\Settings;
use CakeDC\Api\TestSuite\IntegrationTestCase;

/**
 * Requests authorized by CachedApiRbac, the adapter an application enables with its own initializer.
 */
class CachedApiRbacPipelineTest extends IntegrationTestCase
{
    use ConfigTrait;

    /**
     * Cache engine CachedApiRbac stores the permissions map in.
     */
    protected const CACHE = '_cakedc_api_auth_';

    /**
     * Cache key of the permissions map.
     */

    /**
     * User with the `Lorem ipsum dolor sit amet` role.
     */
    protected const OTHER_ROLE_USER = Settings::USER4;

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('App.fullBaseUrl', 'http://example.com');
        $this->_tokenAccess();
        // tests/Config/api.php is loaded again for every request, so the provider is set through its hook
        Configure::write('Test.Api.Middleware', [
            'apiAuthorize' => ['request' => CachedApiInitializer::class],
        ]);
        Cache::drop(static::CACHE);
        Cache::setConfig(static::CACHE, ['className' => 'Array']);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Cache::drop(static::CACHE);
        Configure::delete('Test.Api.Middleware');
        Configure::delete('Test.Api.Permissions');
        Configure::delete('CakeDC/Auth.api_permissions');
    }

    /**
     * Replaces the permission rules for the next requests.
     *
     * The map is built once and kept in the cache, so the cache is cleared to apply new rules.
     *
     * @param array $rules Permission rules.
     * @return void
     */
    protected function setPermissions(array $rules): void
    {
        Configure::write('Test.Api.Permissions', $rules);
        Configure::write('CakeDC/Auth.api_permissions', $rules);
        Cache::clear(static::CACHE);
    }

    /**
     * @param string $url Url.
     * @param string|null $userId User to log in as, null for no login.
     * @param array $data Query parameters.
     * @return array
     */
    protected function getAs(string $url, ?string $userId, array $data = []): array
    {
        $this->defaultUserId = $userId;
        $this->sendRequest($url, 'GET', $data);

        return $this->getJsonResponse();
    }

    /**
     * @param array $result Response.
     * @return void
     */
    protected function assertDenied(array $result): void
    {
        $this->assertSame('error', $result['status'] ?? null);
    }

    public function testRequestUsesTheCachedPermissionsMap(): void
    {
        $rule = ['role' => 'admin', 'service' => 'articles', 'action' => '*', 'method' => '*', 'allowed' => true];
        $this->setPermissions([$rule]);
        $key = CachedApiRbac::cacheKey([$rule]);
        $this->assertNull(Cache::read($key, static::CACHE));

        $this->assertSuccess($this->getAs('/articles', Settings::USER1));
        $this->assertSame(['admin' => ['articles' => [0 => 0]]], Cache::read($key, static::CACHE));
    }

    public function testAllowAndDenyByRole(): void
    {
        $this->setPermissions([
            ['role' => 'admin', 'service' => 'articles', 'action' => '*', 'method' => '*', 'allowed' => true],
        ]);
        $this->assertSuccess($this->getAs('/articles', Settings::USER1));
        $this->assertDenied($this->getAs('/articles', static::OTHER_ROLE_USER));
    }

    public function testAllowAndDenyByService(): void
    {
        $this->setPermissions([
            ['role' => '*', 'service' => 'authors', 'action' => '*', 'method' => '*', 'allowed' => true],
        ]);
        $this->assertSuccess($this->getAs('/authors', Settings::USER1));
        $this->assertDenied($this->getAs('/articles', Settings::USER1));
    }

    public function testDeniedRuleOfTheRoleWins(): void
    {
        $this->setPermissions([
            ['role' => 'admin', 'service' => 'articles', 'action' => '*', 'method' => '*', 'allowed' => false],
            ['role' => '*', 'service' => '*', 'action' => '*', 'method' => '*', 'allowed' => true],
        ]);
        $this->assertDenied($this->getAs('/articles', Settings::USER1));
        $this->assertSuccess($this->getAs('/articles', static::OTHER_ROLE_USER));
        $this->assertSuccess($this->getAs('/authors', Settings::USER1));
    }

    public function testBypassAuthAllowsWithoutLogin(): void
    {
        $this->setPermissions([
            ['role' => '*', 'service' => 'authors', 'action' => '*', 'method' => '*', 'bypassAuth' => true],
            ['role' => '*', 'service' => 'articles', 'action' => '*', 'method' => '*', 'allowed' => true],
        ]);
        $this->assertSuccess($this->getAs('/authors', null));
        // `allowed` needs a logged in user
        $this->assertDenied($this->getAs('/articles', null));
        $this->assertSuccess($this->getAs('/articles', Settings::USER1));
    }

    public function testBypassAuthFirstAppliesOnlyToTheNamedService(): void
    {
        $this->setPermissions([
            ['bypassAuth' => true, 'role' => '*', 'service' => 'authors', 'action' => '*', 'method' => '*'],
        ]);
        $this->assertDenied($this->getAs('/articles', null));
        $this->assertSuccess($this->getAs('/authors', null));
    }

    public function testAllowedFirstAppliesOnlyToTheNamedService(): void
    {
        $this->setPermissions([
            ['allowed' => true, 'role' => '*', 'service' => 'authors', 'action' => '*', 'method' => '*'],
        ]);
        $this->assertDenied($this->getAs('/articles', Settings::USER1));
        $this->assertSuccess($this->getAs('/authors', Settings::USER1));
    }

    public function testAllowedFirstAppliesOnlyToTheNamedRoleAndMethod(): void
    {
        $this->setPermissions([
            ['allowed' => true, 'role' => 'admin', 'service' => '*', 'action' => '*', 'method' => 'POST'],
            ['allowed' => true, 'service' => 'authors', 'action' => '*', 'role' => 'admin'],
        ]);
        $this->assertDenied($this->getAs('/articles', Settings::USER1));
        $this->assertDenied($this->getAs('/authors', static::OTHER_ROLE_USER));
        $this->assertSuccess($this->getAs('/authors', Settings::USER1));
    }

    public function testRelationOfAForbiddenServiceIsLeftOut(): void
    {
        $this->_loadDefaultExtensions('CakeDC/Api.CrudRelations');
        $this->setPermissions([
            ['role' => '*', 'service' => ['articles'], 'action' => '*', 'method' => '*', 'allowed' => true],
        ]);
        $result = $this->getAs('/articles/1', Settings::USER1, ['include_relations' => 'authors']);
        $this->assertSuccess($result);
        $this->assertSame('First Article', Hash::get($result, 'data.title'));
        $this->assertNull(Hash::get($result, 'data.author'));
    }

    public function testRelationOfAnAllowedServiceIsEmbedded(): void
    {
        $this->_loadDefaultExtensions('CakeDC/Api.CrudRelations');
        $this->setPermissions([
            ['role' => '*', 'service' => ['articles', 'authors'], 'action' => '*', 'method' => '*', 'allowed' => true],
        ]);
        $result = $this->getAs('/articles/1', Settings::USER1, ['include_relations' => 'authors']);
        $this->assertSuccess($result);
        $this->assertSame('Electra', Hash::get($result, 'data.author.first_name'));
    }

    public function testRelationIsCheckedForTheRoleOfTheUser(): void
    {
        $this->_loadDefaultExtensions('CakeDC/Api.CrudRelations');
        $this->setPermissions([
            ['role' => '*', 'service' => 'articles', 'action' => '*', 'method' => '*', 'allowed' => true],
            ['role' => 'admin', 'service' => 'authors', 'action' => 'index', 'method' => 'GET', 'allowed' => true],
        ]);
        $result = $this->getAs('/articles/1', Settings::USER1, ['include_relations' => 'authors']);
        $this->assertSuccess($result);
        $this->assertSame('Electra', Hash::get($result, 'data.author.first_name'));

        $result = $this->getAs('/articles/1', static::OTHER_ROLE_USER, ['include_relations' => 'authors']);
        $this->assertSuccess($result);
        $this->assertNull(Hash::get($result, 'data.author'));
    }

    public function testChangedRulesTakeEffectWithoutClearingTheCache(): void
    {
        $this->setPermissions([
            ['role' => '*', 'service' => 'articles', 'action' => '*', 'method' => '*', 'allowed' => true],
        ]);
        $this->assertSuccess($this->getAs('/articles', Settings::USER1));

        // the cache key depends on the rules, so the new rules build a new map
        $rules = [['role' => '*', 'service' => 'authors', 'action' => '*', 'method' => '*', 'allowed' => true]];
        Configure::write('Test.Api.Permissions', $rules);
        $this->assertDenied($this->getAs('/articles', Settings::USER1));
        $this->assertSuccess($this->getAs('/authors', Settings::USER1));
    }

    public function testCamelizedServiceNameMatchesAsWithApiRbac(): void
    {
        $this->setPermissions([
            ['role' => '*', 'service' => 'Articles', 'action' => '*', 'method' => '*', 'allowed' => true],
        ]);
        $this->assertSuccess($this->getAs('/articles', Settings::USER1));
    }

    public function testFirstMatchingRuleWinsAcrossRoles(): void
    {
        $this->setPermissions([
            ['role' => '*', 'service' => 'articles', 'action' => '*', 'method' => '*', 'allowed' => false],
            ['role' => 'admin', 'service' => 'articles', 'action' => '*', 'method' => '*', 'allowed' => true],
        ]);
        $this->assertDenied($this->getAs('/articles', Settings::USER1));
    }

    public function testFirstMatchingRuleWinsAcrossServices(): void
    {
        $this->setPermissions([
            ['role' => 'admin', 'service' => '*', 'action' => '*', 'method' => '*', 'allowed' => false],
            ['role' => 'admin', 'service' => 'articles', 'action' => '*', 'method' => '*', 'allowed' => true],
        ]);
        $this->assertDenied($this->getAs('/articles', Settings::USER1));
    }
}
