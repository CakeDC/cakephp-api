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

class PaginationExtensionTest extends IntegrationTestCase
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

    public function testLimitDefault(): void
    {
        $this->sendRequest('/articles', 'GET');
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertEquals(20, $result['pagination']['limit']);
        $this->assertEquals(range(1, 15), Hash::extract($result, 'data.{n}.id'));
    }

    public function testCustomLimit(): void
    {
        $this->sendRequest('/articles', 'GET', ['limit' => 4]);
        $result = $this->getJsonResponse();
        $expected = [
            'page' => 1,
            'limit' => 4,
            'pages' => 4,
            'count' => 15,
        ];
        $this->assertSuccess($result);
        $this->assertEquals($expected, $result['pagination']);
        $this->assertEquals(range(1, 4), Hash::extract($result, 'data.{n}.id'));
    }

    public function testCustomLimitAndPage(): void
    {
        $this->sendRequest('/articles', 'GET', ['limit' => 4, 'page' => 2]);
        $result = $this->getJsonResponse();
        $expected = [
            'page' => 2,
            'limit' => 4,
            'pages' => 4,
            'count' => 15,
        ];
        $this->assertSuccess($result);
        $this->assertEquals($expected, $result['pagination']);
        $this->assertEquals(range(5, 8), Hash::extract($result, 'data.{n}.id'));
    }

    public function testNegativeLimitFallsBackToTheDefaultLimit(): void
    {
        // a negative limit used to reach the query: an SQL error on mysql and pgsql, no limit on sqlite
        $this->sendRequest('/articles', 'GET', ['limit' => -1]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertSame(20, $result['pagination']['limit']);
        $this->assertCount(15, $result['data']);
    }

    public function testLimitAboveTheMaximumIsCapped(): void
    {
        $this->sendRequest('/articles', 'GET', ['limit' => 1000]);
        $result = $this->getJsonResponse();
        $this->assertSuccess($result);
        $this->assertSame(20, $result['pagination']['limit']);
    }

    public function testPageBelowOneFallsBackToTheFirstPage(): void
    {
        // Query::page() throws for a page below 1, which became an HTTP 500
        foreach ([-2, '0'] as $page) {
            $this->sendRequest('/articles', 'GET', ['limit' => 4, 'page' => $page]);
            $result = $this->getJsonResponse();
            $this->assertSuccess($result);
            $this->assertSame(1, $result['pagination']['page'], (string)$page);
            $this->assertEquals(range(1, 4), Hash::extract($result, 'data.{n}.id'), (string)$page);
        }
    }
}
