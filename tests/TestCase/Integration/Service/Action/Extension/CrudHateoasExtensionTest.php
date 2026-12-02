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

namespace CakeDC\Api\Test\TestCase\Integration\Service\Action\Extension;

use Cake\Core\Configure;
use Cake\Utility\Hash;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\Test\Settings;
use CakeDC\Api\TestSuite\IntegrationTestCase;

/**
 * Class CrudHateoasExtensionTest
 *
 * @package CakeDC\Api\Test\TestCase\Integration\Service\Extension
 */
class CrudHateoasExtensionTest extends IntegrationTestCase
{
    use ConfigTrait;

    /**
     * setUp
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('App.fullBaseUrl', 'http://example.com');
        $this->_tokenAccess();
        $this->_loadDefaultExtensions('CakeDC/Api.CrudHateoas');
        $this->_loadDefaultExtensions('CakeDC/Api.Paginate');
        $this->getDefaultUser(Settings::USER1);
    }

    /**
     * tearDown
     *
     * @return void
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        Configure::write('Test.Api.Extension');
    }

    public function testView(): void
    {
        $this->sendRequest('/articles/1', 'GET', []);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $links = [
            [
                'name' => 'self',
                'href' => 'http://example.com/api/articles/1',
                'rel' => '/api/articles/1',
                'method' => 'GET',
            ],
            [
                'name' => 'articles:edit',
                'href' => 'http://example.com/api/articles/1',
                'rel' => '/api/articles/1',
                'method' => 'PUT',
            ],
            [
                'name' => 'articles:delete',
                'href' => 'http://example.com/api/articles/1',
                'rel' => '/api/articles/1',
                'method' => 'DELETE',
            ],
            [
                'name' => 'articles:index',
                'href' => 'http://example.com/api/articles',
                'rel' => '/api/articles',
                'method' => 'GET',
            ],
        ];
        $this->assertEquals($links, Hash::get($result, 'links'));
    }

    public function testIndex(): void
    {
        $this->sendRequest('/articles', 'GET', ['limit' => 4]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $links = [
            [
                'name' => 'self',
                'href' => 'http://example.com/api/articles',
                'rel' => '/api/articles',
                'method' => 'GET',
            ],
            [
                'name' => 'articles:add',
                'href' => 'http://example.com/api/articles',
                'rel' => '/api/articles',
                'method' => 'POST',
            ],
        ];
        $this->assertEquals($links, Hash::get($result, 'links'));
    }

    public function testViewNested(): void
    {
        $this->sendRequest('/authors/1/articles/1', 'GET', []);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $links = [
            [
                'name' => 'self',
                'href' => 'http://example.com/api/authors/1/articles/1',
                'rel' => '/api/authors/1/articles/1',
                'method' => 'GET',
            ],
            [
                'name' => 'articles:edit',
                'href' => 'http://example.com/api/authors/1/articles/1',
                'rel' => '/api/authors/1/articles/1',
                'method' => 'PUT',
            ],
            [
                'name' => 'articles:delete',
                'href' => 'http://example.com/api/authors/1/articles/1',
                'rel' => '/api/authors/1/articles/1',
                'method' => 'DELETE',
            ],
            [
                'name' => 'articles:index',
                'href' => 'http://example.com/api/authors/1/articles',
                'rel' => '/api/authors/1/articles',
                'method' => 'GET',
            ],
            [
                'name' => 'authors:view',
                'href' => 'http://example.com/api/authors/1',
                'rel' => '/api/authors/1',
                'method' => 'GET',
            ],
        ];
        $this->assertEquals($links, Hash::get($result, 'links'));
    }

    public function testIndexNested(): void
    {
        $this->sendRequest('/authors/1/articles', 'GET', ['limit' => 4]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $links = [
            [
                'name' => 'self',
                'href' => 'http://example.com/api/authors/1/articles',
                'rel' => '/api/authors/1/articles',
                'method' => 'GET',
            ],
            [
                'name' => 'articles:add',
                'href' => 'http://example.com/api/authors/1/articles',
                'rel' => '/api/authors/1/articles',
                'method' => 'POST',
            ],
            [
                'name' => 'authors:view',
                'href' => 'http://example.com/api/authors/1',
                'rel' => '/api/authors/1',
                'method' => 'GET',
            ],
        ];
        $this->assertEquals($links, Hash::get($result, 'links'));
    }

    /**
     * A view on a table with HasMany associations also links to the nested index of each association.
     */
    public function testViewWithHasManyAddsNestedIndexLinks(): void
    {
        $this->sendRequest('/authors/1', 'GET', []);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $links = [
            [
                'name' => 'self',
                'href' => 'http://example.com/api/authors/1',
                'rel' => '/api/authors/1',
                'method' => 'GET',
            ],
            [
                'name' => 'authors:edit',
                'href' => 'http://example.com/api/authors/1',
                'rel' => '/api/authors/1',
                'method' => 'PUT',
            ],
            [
                'name' => 'authors:delete',
                'href' => 'http://example.com/api/authors/1',
                'rel' => '/api/authors/1',
                'method' => 'DELETE',
            ],
            [
                'name' => 'authors:index',
                'href' => 'http://example.com/api/authors',
                'rel' => '/api/authors',
                'method' => 'GET',
            ],
            [
                'name' => 'articles:index',
                'href' => 'http://example.com/api/authors/1/articles',
                'rel' => '/api/authors/1/articles',
                'method' => 'GET',
            ],
        ];
        $this->assertEquals($links, Hash::get($result, 'links'));
    }

    /**
     * Actions other than view and index get an empty links list.
     */
    public function testOtherActionsGetEmptyLinks(): void
    {
        $this->sendRequest('/articles/1', 'DELETE', []);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertSame([], Hash::get($result, 'links'));
    }
}
