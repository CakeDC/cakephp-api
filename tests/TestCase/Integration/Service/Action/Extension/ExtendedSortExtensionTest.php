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

class ExtendedSortExtensionTest extends IntegrationTestCase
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
        $this->_loadDefaultExtensions('CakeDC/Api.ExtendedSort');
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
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => json_encode(['id' => 'asc'], JSON_THROW_ON_ERROR)]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals(range(1, 4), Hash::extract($result, 'data.{n}.id'));
    }

    public function testSortByIdDesc(): void
    {
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => json_encode(['id' => 'desc'], JSON_THROW_ON_ERROR)]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals(array_reverse(range(12, 15)), Hash::extract($result, 'data.{n}.id'));
    }

    public function testSortByName(): void
    {
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => json_encode(['first_name' => 'asc'], JSON_THROW_ON_ERROR)]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([7, 5, 11, 15], Hash::extract($result, 'data.{n}.id'));

        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => json_encode(['first_name' => 'asc', 'last_name' => 'asc'], JSON_THROW_ON_ERROR)]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([7, 5, 11, 15], Hash::extract($result, 'data.{n}.id'));
    }

    public function testSortByFirstNameDesc(): void
    {
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => json_encode(['first_name' => 'desc'], JSON_THROW_ON_ERROR)]);

        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([4, 9, 14, 10], Hash::extract($result, 'data.{n}.id'));
    }

    public function testDefaultOrder(): void
    {
        $this->_addSettingByPath('Service.authors.Action.Index.Extension', [
            'CakeDC/Api.ExtendedSort' => ['order' => ['Authors.last_name' => 'desc']],
        ]);
        $this->sendRequest('/authors', 'GET', ['limit' => 4]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([2, 11, 8, 15], Hash::extract($result, 'data.{n}.id'));

        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => json_encode(['first_name' => 'asc'], JSON_THROW_ON_ERROR)]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([7, 5, 11, 15], Hash::extract($result, 'data.{n}.id'));
    }

    public function testInvalidJsonIsIgnored(): void
    {
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => '{not json']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals(range(1, 4), Hash::extract($result, 'data.{n}.id'));
    }

    public function testInvalidEntriesAreIgnored(): void
    {
        $sort = [
            '(CASE WHEN 1=1 THEN first_name END)' => 'asc',
            'unknown_field' => 'asc',
            'Authors.last_name' => 'foo',
            'id' => ['desc'],
        ];
        // the SQL expression and the unknown field are rejected; Authors.last_name and id
        // survive with their invalid directions normalized to asc, and all last names are
        // unique, so id never changes the order
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => json_encode($sort, JSON_THROW_ON_ERROR)]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([9, 3, 7, 1], Hash::extract($result, 'data.{n}.id'));
    }

    public function testSortableFields(): void
    {
        $this->_addSettingByPath('Service.authors.Action.Index.Extension', [
            'CakeDC/Api.ExtendedSort' => ['sortableFields' => ['Authors.last_name']],
        ]);
        $sort = ['first_name' => 'desc', 'last_name' => 'asc'];
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => json_encode($sort, JSON_THROW_ON_ERROR)]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([9, 3, 7, 1], Hash::extract($result, 'data.{n}.id'));
    }

    public function testDefaultOrderIsTieBreaker(): void
    {
        $this->_addSettingByPath('Service.authors.Action.Index.Extension', [
            'CakeDC/Api.ExtendedSort' => ['order' => ['id' => 'desc']],
        ]);
        $this->sendRequest('/authors', 'GET', ['limit' => 9, 'sort' => json_encode(['first_name' => 'asc'], JSON_THROW_ON_ERROR)]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([7, 5, 11, 15, 1, 2, 3, 12, 8], Hash::extract($result, 'data.{n}.id'));
    }

    public function testListAndNumericKeyEntriesAreIgnored(): void
    {
        // a numeric key makes CakePHP emit the value verbatim, so list elements and numeric
        // object keys are rejected, including the formerly accepted list form ["first_name"]
        $payloads = [
            '["(CASE WHEN 1=1 THEN first_name END)"]',
            '{"0": "(CASE WHEN 1=1 THEN first_name END)"}',
            '["first_name"]',
        ];
        foreach ($payloads as $sort) {
            $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => $sort]);
            $result = $this->getJsonResponse();
            $this->assertSuccess($result);
            $this->assertEquals(range(1, 4), Hash::extract($result, 'data.{n}.id'), $sort);
        }
    }

    public function testUnlistedAssociationFieldIsIgnored(): void
    {
        $this->_loadDefaultExtensions('CakeDC/Api.CrudRelations');
        $sort = json_encode(['Authors.first_name' => 'asc'], JSON_THROW_ON_ERROR);
        $this->sendRequest('/articles', 'GET', ['limit' => 2, 'sort' => $sort, 'include_relations' => 'authors']);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([1, 2], Hash::extract($result, 'data.{n}.id'));
    }

    public function testNonStringDirectionFallsBackToAsc(): void
    {
        $sort = json_encode(['last_name' => ['desc']], JSON_THROW_ON_ERROR);
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => $sort]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals([9, 3, 7, 1], Hash::extract($result, 'data.{n}.id'));
    }

    public function testInvalidJsonIsLogged(): void
    {
        Log::setConfig('ext_sort_test', ['className' => 'Array', 'scopes' => ['api'], 'levels' => ['debug']]);
        try {
            $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => '{not json']);
            $this->assertSuccess($this->getJsonResponse());
            $logs = implode("\n", Log::engine('ext_sort_test')->read());
        } finally {
            Log::drop('ext_sort_test');
        }
        $this->assertStringContainsString('ignored invalid sort JSON "{not json".', $logs);
        $this->assertStringNotContainsString('sortableFields', $logs);
    }

    public function testSortByAliasedField(): void
    {
        $sort = json_encode(['Authors.id' => 'desc'], JSON_THROW_ON_ERROR);
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => $sort]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals(array_reverse(range(12, 15)), Hash::extract($result, 'data.{n}.id'));
    }

    public function testOtherTableAliasSortIsIgnored(): void
    {
        $sort = json_encode(['Articles.id' => 'desc'], JSON_THROW_ON_ERROR);
        $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => $sort]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals(range(1, 4), Hash::extract($result, 'data.{n}.id'));
    }

    public function testIgnoredEntriesAreLoggedOnce(): void
    {
        Log::setConfig('ext_sort_test', ['className' => 'Array', 'scopes' => ['api'], 'levels' => ['debug']]);
        try {
            $sort = '{"bogus": "asc", "Articles.id": "desc", "last_name": "asc"}';
            $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => $sort]);
            $this->assertSuccess($this->getJsonResponse());
            $this->sendRequest('/authors', 'GET', ['limit' => 4, 'sort' => '["first_name"]']);
            $this->assertSuccess($this->getJsonResponse());
            $logs = Log::engine('ext_sort_test')->read();
        } finally {
            Log::drop('ext_sort_test');
        }
        $this->assertCount(2, $logs);
        $this->assertStringContainsString('ignored sort field "bogus", sort field "Articles.id". Allowed fields', $logs[0]);
        $this->assertStringContainsString('ignored list entry "first_name" (use the object form {"field": "asc"})', $logs[1]);
    }
}
