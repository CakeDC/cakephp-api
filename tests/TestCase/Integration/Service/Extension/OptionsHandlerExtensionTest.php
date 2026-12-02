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

namespace CakeDC\Api\Test\TestCase\Integration\Service\Extension;

use Cake\Core\Configure;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\Test\Settings;
use CakeDC\Api\TestSuite\IntegrationTestCase;

class OptionsHandlerExtensionTest extends IntegrationTestCase
{
    use ConfigTrait;

    protected array $fixtures = [
        'plugin.CakeDC/Api.Users',
        'plugin.CakeDC/Api.Articles',
        'plugin.CakeDC/Api.Authors',
        'plugin.CakeDC/Api.Tags',
        'plugin.CakeDC/Api.ArticlesTags',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('App.fullBaseUrl', 'http://example.com');
        $this->_tokenAccess();
        $this->getDefaultUser(Settings::USER1);
    }

    /**
     * Enables the OptionsHandler service extension for the articles service.
     *
     * @return void
     */
    protected function enableOptionsHandler(): void
    {
        $this->_addSettingByPath('Service.articles.options.Extension', ['CakeDC/Api.OptionsHandler']);
    }

    /**
     * Only the auth service is allowed, so any articles request is forbidden.
     *
     * @return void
     */
    protected function forbidArticles(): void
    {
        Configure::write('Test.Api.Permissions', [
            ['role' => '*', 'service' => 'auth', 'action' => '*', 'bypassAuth' => true],
        ]);
    }

    /**
     * Asserts the response carries the default CorsExtension headers.
     *
     * @return void
     */
    protected function assertCorsHeaders(): void
    {
        $this->assertHeader('Access-Control-Allow-Origin', '*');
        $this->assertHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS, HEAD, PATCH');
        $this->assertHeader(
            'Access-Control-Allow-Headers',
            'X-CSRF-Token, Content-Type, Access-Control-Allow-Headers, Access-Control-Allow-Origin, '
            . 'Authorization, X-Requested-With',
        );
        $this->assertHeader('Access-Control-Allow-Credentials', 'true');
        $this->assertHeader('Access-Control-Max-Age', '300');
    }

    public function testPreflightIsAnsweredWithCorsHeaders(): void
    {
        $this->enableOptionsHandler();
        $this->_request['headers']['Origin'] = 'http://foobar.com';
        $this->_request['headers']['Access-Control-Request-Method'] = 'POST';
        $this->sendRequest('/articles', 'OPTIONS', []);

        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        // the describe action mapped to OPTIONS /articles is not executed
        $this->assertNull($result['data']);
        $this->assertCorsHeaders();
    }

    public function testOptionsOnRecordRouteIsAnsweredWithoutAction(): void
    {
        $this->enableOptionsHandler();
        $this->_request['headers']['Origin'] = 'http://foobar.com';
        $this->sendRequest('/articles/1', 'OPTIONS', []);

        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertNull($result['data']);
        $this->assertCorsHeaders();
    }

    public function testOptionsWithoutOriginHasNoCorsHeaders(): void
    {
        $this->enableOptionsHandler();
        $this->sendRequest('/articles', 'OPTIONS', []);

        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertNull($result['data']);
        $this->assertFalse($this->_response->hasHeader('Access-Control-Allow-Origin'));
    }

    public function testWithoutExtensionOptionsRunsDescribeAction(): void
    {
        $this->_request['headers']['Origin'] = 'http://foobar.com';
        $this->sendRequest('/articles', 'OPTIONS', []);

        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertArrayHasKey('schema', $result['data']);
        $this->assertFalse($this->_response->hasHeader('Access-Control-Allow-Origin'));
    }

    public function testNonOptionsRequestIsDispatchedToAction(): void
    {
        $this->enableOptionsHandler();
        $this->_request['headers']['Origin'] = 'http://foobar.com';
        $this->sendRequest('/articles/1', 'GET', []);

        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertSame(1, $result['data']['id']);
        $this->assertFalse($this->_response->hasHeader('Access-Control-Allow-Origin'));
    }

    public function testPreflightSkipsAuthorization(): void
    {
        $this->enableOptionsHandler();
        $this->forbidArticles();
        $this->_request['headers']['Origin'] = 'http://foobar.com';
        $this->sendRequest('/articles', 'OPTIONS', []);

        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertNull($result['data']);
        $this->assertCorsHeaders();
    }

    public function testForbiddenResponseGetsForcedCorsHeaders(): void
    {
        $this->enableOptionsHandler();
        $this->forbidArticles();
        $this->_request['headers']['Origin'] = 'http://foobar.com';
        $this->sendRequest('/articles', 'GET', []);

        $result = $this->getJsonResponse();
        $this->assertError($result, 403);
        $this->assertNull($result['data']);
        $this->assertCorsHeaders();
    }

    public function testForbiddenResponseWithoutExtensionHasNoCorsHeaders(): void
    {
        $this->forbidArticles();
        $this->_request['headers']['Origin'] = 'http://foobar.com';
        $this->sendRequest('/articles', 'GET', []);

        $result = $this->getJsonResponse();
        $this->assertError($result, 403);
        $this->assertFalse($this->_response->hasHeader('Access-Control-Allow-Origin'));
    }
}
