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
use Cake\Log\Log;
use Cake\Utility\Hash;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\Test\Settings;
use CakeDC\Api\TestSuite\IntegrationTestCase;

/**
 * Class SortExtensionTest
 *
 * @package CakeDC\Api\Test\TestCase\Integration\Service\Extension
 */
class SortExtensionTest extends IntegrationTestCase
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
        $this->_loadDefaultExtensions('CakeDC/Api.Sort');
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

    public function testDefault(): void
    {
        $this->sendRequest('/articles', 'GET');
        $result = $this->getJsonResponse();
        $expected = [
            'page' => 1,
            'limit' => 20,
            'pages' => 1,
            'count' => 15,
        ];
        $this->assertSuccess($result);
        $this->assertEquals($expected, $result['pagination']);
    }

    public function testSortById(): void
    {
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => 'id']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals(range(1, 4), Hash::extract($result, 'data.{n}.id'));
    }

    public function testSortByIdDesc(): void
    {
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => 'id', 'direction' => 'desc']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals(array_reverse(range(12, 15)), Hash::extract($result, 'data.{n}.id'));
    }

    public function testSortByName(): void
    {
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => 'first_name']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([7, 5, 11, 15], Hash::extract($result, 'data.{n}.id'));
    }

    public function testSortByNameDesc(): void
    {
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => 'first_name', 'direction' => 'desc']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([4, 9, 14, 10], Hash::extract($result, 'data.{n}.id'));
    }

    public function testSortByAliasedField(): void
    {
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => 'Authors.id', 'direction' => 'desc']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals(array_reverse(range(12, 15)), Hash::extract($result, 'data.{n}.id'));
    }

    public function testDefaultOrder(): void
    {
        $this->_addSettingByPath('Service.authors.Action.Index.Extension', [
            'CakeDC/Api.Sort' => ['order' => ['Authors.last_name' => 'desc']],
        ]);
        $this->sendRequest('/authors', 'GET', ['limit' => 4]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([2, 11, 8, 15], Hash::extract($result, 'data.{n}.id'));
    }

    public function testRequestSortOverridesDefaultOrder(): void
    {
        $this->_addSettingByPath('Service.authors.Action.Index.Extension', [
            'CakeDC/Api.Sort' => ['order' => ['Authors.last_name' => 'desc']],
        ]);
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => 'first_name']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([7, 5, 11, 15], Hash::extract($result, 'data.{n}.id'));
    }

    public function testUnknownSortFieldFallsBackToDefaultOrder(): void
    {
        $this->_addSettingByPath('Service.authors.Action.Index.Extension', [
            'CakeDC/Api.Sort' => ['order' => ['Authors.last_name' => 'desc']],
        ]);
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => 'unknown_field']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([2, 11, 8, 15], Hash::extract($result, 'data.{n}.id'));
    }

    public function testSqlExpressionSortIsIgnored(): void
    {
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => '(CASE WHEN 1=1 THEN first_name END)']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals(range(1, 4), Hash::extract($result, 'data.{n}.id'));
    }

    public function testInvalidDirectionFallsBackToAsc(): void
    {
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => 'last_name', 'direction' => 'foo']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([9, 3, 7, 1], Hash::extract($result, 'data.{n}.id'));
    }

    public function testSortableFields(): void
    {
        $this->_addSettingByPath('Service.authors.Action.Index.Extension', [
            'CakeDC/Api.Sort' => ['sortableFields' => ['Authors.last_name']],
        ]);
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => 'last_name']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([9, 3, 7, 1], Hash::extract($result, 'data.{n}.id'));

        // first_name is not whitelisted, so it is ignored
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => 'first_name']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals(range(1, 4), Hash::extract($result, 'data.{n}.id'));
    }

    public function testDefaultOrderIsTieBreaker(): void
    {
        $this->_addSettingByPath('Service.authors.Action.Index.Extension', [
            'CakeDC/Api.Sort' => ['order' => ['Authors.id' => 'desc']],
        ]);
        $this->sendRequest('/authors', 'GET', ['limit' => 9, 'sort' => 'first_name']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([7, 5, 11, 15, 1, 2, 3, 12, 8], Hash::extract($result, 'data.{n}.id'));
    }

    public function testRequestSortReplacesSameDefaultOrderField(): void
    {
        $this->_addSettingByPath('Service.authors.Action.Index.Extension', [
            'CakeDC/Api.Sort' => ['order' => ['first_name' => 'desc']],
        ]);
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => 'Authors.first_name']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([7, 5, 11, 15], Hash::extract($result, 'data.{n}.id'));
    }

    public function testSortableOwnFieldIsQualifiedWithJoinedAssociation(): void
    {
        $this->_loadDefaultExtensions('CakeDC/Api.CrudRelations');
        $this->_addSettingByPath('Service.articles.Action.Index.Extension', [
            'CakeDC/Api.Sort' => ['sortableFields' => ['id']],
        ]);
        $this->sendRequest('/articles', 'GET', ['limit' => 4, 'sort' => 'id', 'direction' => 'desc', 'include_relations' => 'authors']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([15, 14, 13, 12], Hash::extract($result, 'data.{n}.id'));
    }

    public function testSortableAssociationField(): void
    {
        $this->_loadDefaultExtensions('CakeDC/Api.CrudRelations');
        $this->_addSettingByPath('Service.articles.Action.Index.Extension', [
            'CakeDC/Api.Sort' => [
                'sortableFields' => ['Authors.first_name'],
                'order' => ['Articles.id' => 'asc'],
            ],
        ]);
        $this->sendRequest('/articles', 'GET', ['limit' => 4, 'sort' => 'Authors.first_name', 'include_relations' => 'authors']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([5, 12, 1, 10], Hash::extract($result, 'data.{n}.id'));
    }

    public function testOtherTableAliasSortIsIgnored(): void
    {
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => 'Articles.id', 'direction' => 'desc']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals(range(1, 4), Hash::extract($result, 'data.{n}.id'));
    }

    public function testSortableFieldsMatchAliasedRequestField(): void
    {
        $this->_addSettingByPath('Service.authors.Action.Index.Extension', [
            'CakeDC/Api.Sort' => ['sortableFields' => ['last_name']],
        ]);
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => 'Authors.last_name']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([9, 3, 7, 1], Hash::extract($result, 'data.{n}.id'));
    }

    public function testDefaultOrderWithNumericKey(): void
    {
        $this->_addSettingByPath('Service.authors.Action.Index.Extension', [
            'CakeDC/Api.Sort' => ['order' => ['Authors.id DESC']],
        ]);
        $this->sendRequest('/authors', 'GET', ['limit' => 4]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals(array_reverse(range(12, 15)), Hash::extract($result, 'data.{n}.id'));
    }

    public function testUppercaseDirection(): void
    {
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => 'id', 'direction' => 'DESC']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals(array_reverse(range(12, 15)), Hash::extract($result, 'data.{n}.id'));
    }

    public function testArraySortParamIsIgnored(): void
    {
        // sent as a raw query string, because sendRequest() drops array values from $data
        $this->sendRequest('/authors?sort[]=first_name&direction[]=desc', 'GET', ['limit' => 4]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals(range(1, 4), Hash::extract($result, 'data.{n}.id'));
    }

    public function testUnqualifiedDefaultOrderWithJoinedAssociation(): void
    {
        // `id` exists on both articles and authors; the default order must be qualified
        $this->_loadDefaultExtensions('CakeDC/Api.CrudRelations');
        $this->_addSettingByPath('Service.articles.Action.Index.Extension', [
            'CakeDC/Api.Sort' => ['order' => ['id' => 'desc']],
        ]);
        $this->sendRequest('/articles', 'GET', ['limit' => 2, 'include_relations' => 'authors']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([15, 14], Hash::extract($result, 'data.{n}.id'));
    }

    public function testIgnoredSortFieldIsLogged(): void
    {
        Log::setConfig('sort_test', ['className' => 'Array', 'scopes' => ['api'], 'levels' => ['debug']]);
        try {
            $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => 'bogus']);
            $this->assertSuccess($this->getJsonResponse());
            $this->sendRequest('/authors', 'GET', ['limit' => 4]);
            $this->assertSuccess($this->getJsonResponse());
            $logs = Log::engine('sort_test')->read();
        } finally {
            Log::drop('sort_test');
        }
        // one line for the ignored field, nothing for the request without a sort
        $this->assertCount(1, $logs);
        $this->assertStringContainsString('ignored sort field "bogus". Allowed fields can be listed in sortableFields.', $logs[0]);
    }
}
