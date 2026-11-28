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

namespace CakeDC\Api\Test\TestCase\Integration\Service;

use Cake\Core\Configure;
use Cake\Utility\Hash;
use CakeDC\Api\Test\App\Service\v1\ArticlesService as V1ArticlesService;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\Test\Settings;
use CakeDC\Api\TestSuite\IntegrationTestCase;

/**
 * Versioned URLs (`Api.useVersioning`) through the test app.
 *
 * `tests/App/Service/v1/ArticlesService` adds an `about` route reporting the
 * class that served the request and its version; the unversioned
 * `tests/App/Service/ArticlesService` has no such route.
 */
class VersioningTest extends IntegrationTestCase
{
    use ConfigTrait;

    protected array $fixtures = [
        'plugin.CakeDC/Api.Users',
        'plugin.CakeDC/Api.Articles',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('App.fullBaseUrl', 'http://example.com');
        $this->_tokenAccess();
        $this->getDefaultUser(Settings::USER1);
    }

    protected function tearDown(): void
    {
        Configure::delete('Test.Api');
        parent::tearDown();
    }

    /**
     * Writes `Api.*` settings over the test app config (`tests/Config/api.php`).
     *
     * The config file resets `Api` on every load, so changes go through `Test.Api.Config`.
     *
     * @param array<string, mixed> $settings Settings keyed by path below `Api`.
     * @return void
     */
    protected function apiConfig(array $settings): void
    {
        Configure::delete('Test.Api.Config');
        $config = require CONFIG . 'api.php';
        foreach ($settings as $path => $value) {
            $config = Hash::insert($config, 'Api.' . $path, $value);
        }
        Configure::write('Test.Api.Config', $config);
    }

    public function testVersionedUrlIsServedByVersionedServiceClass(): void
    {
        $this->apiConfig(['useVersioning' => true]);
        $this->sendRequest('/v1/articles/about', 'GET');

        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertSame([
            'service' => V1ArticlesService::class,
            'version' => 'v1',
        ], $result['data']);
    }

    public function testVersionedUrlServesInheritedCrudAndCustomRoutes(): void
    {
        $this->apiConfig(['useVersioning' => true]);

        $this->sendRequest('/v1/articles', 'GET');
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertSame(range(1, 15), Hash::extract($result['data'], '{n}.id'));

        $this->sendRequest('/v1/articles/1', 'GET');
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertSame('First Article', $result['data']['title']);

        // `featured` is declared by the unversioned parent class
        $this->sendRequest('/v1/articles/featured', 'GET');
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertSame(['id', 'title', 'published'], array_keys($result['data'][0]));
    }

    public function testVersionRouteIsNotExposedWithoutVersioning(): void
    {
        $this->sendRequest('/v1/articles/about', 'GET');

        // without versioning `v1` is taken as the service name (a table that does not exist)
        $result = $this->getJsonResponse();
        $this->assertError($result, 404);
        $this->assertErrorMessage($result, 'A route matching `/v1/articles/about` could not be found.');
    }

    public function testUnknownVersionIsServedByTheUnversionedService(): void
    {
        $this->apiConfig(['useVersioning' => true]);

        // there is no Service/v2 namespace: the app's unversioned ArticlesService serves it,
        // not the generic FallbackService, so its own routes stay available
        $this->sendRequest('/v2/articles', 'GET');
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertCount(15, $result['data']);

        $this->sendRequest('/v2/articles/featured', 'GET');
        $this->assertSuccess($this->getJsonResponse());
    }

    public function testVersionSegmentMustBePrefixAndDigits(): void
    {
        $this->apiConfig(['useVersioning' => true]);
        $this->sendRequest('/v1x/articles', 'GET');

        // `v1x` is not a version: it is taken as the service name
        $result = $this->getJsonResponse();
        $this->assertError($result, 404);
        $this->assertErrorMessage($result, 'A route matching `/v1x/articles` could not be found.');
    }

    public function testUnversionedUrlUsesDefaultVersionClass(): void
    {
        $this->apiConfig(['useVersioning' => true, 'defaultVersion' => '1']);
        $this->sendRequest('/articles/about', 'GET');

        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        // a URL without a version is served as the default version
        $this->assertSame([
            'service' => V1ArticlesService::class,
            'version' => 'v1',
        ], $result['data']);
    }

    public function testUnversionedUrlWithoutDefaultVersion(): void
    {
        $this->apiConfig(['useVersioning' => true]);

        // without a default version the app's unversioned ArticlesService serves the URL
        $this->sendRequest('/articles', 'GET');
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertCount(15, $result['data']);

        $this->sendRequest('/articles/featured', 'GET');
        $this->assertSuccess($this->getJsonResponse());
    }

    public function testVersionedServiceOptionsOverride(): void
    {
        $this->apiConfig(['useVersioning' => true, 'defaultVersion' => '1']);
        $this->_addSettingByPath('Service.v1.articles.options.rendererClass', 'CakeDC/Api.Json');

        $this->sendRequest('/v1/articles/1', 'GET');
        $this->assertResponseCode(200);
        $this->assertContentType('application/json');
        // the JSON renderer has no JSend envelope
        $this->assertSame('First Article', $this->getJsonResponse()['title']);

        // a URL without a version is served as the default version, with its options
        $this->sendRequest('/articles/1', 'GET');
        $this->assertContentType('application/json');
        $this->assertSame('First Article', $this->getJsonResponse()['title']);

        // a version without options of its own does not get them
        $this->sendRequest('/v2/articles/1', 'GET');
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertSame('First Article', $result['data']['title']);
    }

    public function testVersionedActionOptionsOverride(): void
    {
        $this->apiConfig(['useVersioning' => true]);
        $this->_addSettingByPath('Service.v1.articles.Action.View.Extension', ['CakeDC/Api.CrudHateoas']);

        $this->sendRequest('/v1/articles/1', 'GET');
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $self = Hash::extract($result, 'links.{n}[name=self]');
        $this->assertSame([[
            'name' => 'self',
            'href' => 'http://example.com/api/v1/articles/1',
            'rel' => '/api/v1/articles/1',
            'method' => 'GET',
        ]], $self);

        // another version does not get the v1 action options
        $this->sendRequest('/v2/articles/1', 'GET');
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertArrayNotHasKey('links', $result);
    }

    public function testUnversionedOptionsStillApplyToTheDefaultVersion(): void
    {
        $this->apiConfig(['useVersioning' => true, 'defaultVersion' => '1']);
        $this->_addSettingByPath('Service.articles.options.rendererClass', 'CakeDC/Api.Json');

        // options an application set before it had versions keep applying to URLs without a version
        $this->sendRequest('/articles/1', 'GET');
        $this->assertContentType('application/json');
        $this->assertSame('First Article', $this->getJsonResponse()['title']);

        // the same service under its version in the URL
        $this->sendRequest('/v1/articles/1', 'GET');
        $this->assertSame('First Article', $this->getJsonResponse()['title']);

        // a version without a class of its own is served by the same unversioned class, with its options
        $this->sendRequest('/v2/articles/1', 'GET');
        $this->assertContentType('application/json');
        $this->assertSame('First Article', $this->getJsonResponse()['title']);
    }

    public function testUnversionedActionOptionsStillApplyToTheDefaultVersion(): void
    {
        $this->apiConfig(['useVersioning' => true, 'defaultVersion' => '1']);
        $this->_addSettingByPath('Service.articles.Action.View.Extension', ['CakeDC/Api.CrudHateoas']);

        // an extension the application set for the service keeps running on a URL without a version
        $this->sendRequest('/articles/1', 'GET');
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertNotEmpty(Hash::extract($result, 'links.{n}[name=self]'));

        // nor can a client skip it by asking for a version that has no class of its own
        $this->sendRequest('/v2/articles/1', 'GET');
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertNotEmpty(Hash::extract($result, 'links.{n}[name=self]'));
    }

    public function testUnversionedOptionsDoNotApplyToVersionedUrls(): void
    {
        $this->apiConfig(['useVersioning' => true]);
        $this->_addSettingByPath('Service.articles.options.rendererClass', 'CakeDC/Api.Json');

        $this->sendRequest('/v1/articles/1', 'GET');
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertSame('First Article', $result['data']['title']);
    }
}
