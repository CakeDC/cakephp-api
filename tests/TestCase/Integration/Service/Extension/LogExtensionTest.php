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
use Cake\Log\Engine\ArrayLog;
use Cake\Log\Log;
use CakeDC\Api\Test\ConfigTrait;
use CakeDC\Api\Test\Settings;
use CakeDC\Api\TestSuite\IntegrationTestCase;

class LogExtensionTest extends IntegrationTestCase
{
    use ConfigTrait;

    /**
     * The plugin's own `api` log config, restored in tearDown.
     *
     * @var array|null
     */
    protected ?array $apiLogConfig = null;

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('App.fullBaseUrl', 'http://example.com');
        $this->_tokenAccess();
        $this->getDefaultUser(Settings::USER1);

        // swap the plugin's File logger for an Array one under the same name, so the
        // plugin bootstrap run by each request does not register the File logger again
        $this->apiLogConfig = Log::getConfig('api');
        Log::drop('api');
        Log::setConfig('api', [
            'className' => 'Array',
            'scopes' => ['api'],
            'levels' => ['info'],
        ]);
    }

    protected function tearDown(): void
    {
        Log::drop('api');
        if ($this->apiLogConfig !== null) {
            Log::setConfig('api', $this->apiLogConfig);
        }
        parent::tearDown();
    }

    /**
     * Enables the Log service extension for the articles service.
     *
     * @return void
     */
    protected function enableLog(): void
    {
        $this->_addSettingByPath('Service.articles.options.Extension', ['CakeDC/Api.Log']);
    }

    /**
     * Returns the entries written to the test logger.
     *
     * @return array<string>
     */
    protected function logEntries(): array
    {
        $engine = Log::engine('api');
        $this->assertInstanceOf(ArrayLog::class, $engine);

        return $engine->read();
    }

    public function testLogsSuccessfulRequest(): void
    {
        $this->enableLog();
        $this->sendRequest('/articles/1', 'GET');
        $this->assertSuccess($this->getJsonResponse());

        $entries = $this->logEntries();
        $this->assertCount(1, $entries);
        $entry = $entries[0];
        $this->assertStringStartsWith('info: Array', $entry);
        $this->assertStringContainsString('[url] => /articles/1', $entry);
        $this->assertStringContainsString('[method] => GET', $entry);
        $this->assertMatchesRegularExpression('/\[duration\] => \d+ms/', $entry);
        $this->assertStringContainsString('[token] => ***', $entry);
        $this->assertStringNotContainsString('yyy', $entry);
        $this->assertStringContainsString('"code": 200', $entry);
        $this->assertStringContainsString('"title": "First Article"', $entry);
    }

    public function testLogsPostInput(): void
    {
        $this->enableLog();
        $this->sendRequest('/articles', 'POST', ['title' => 'Logged title']);
        $this->assertSuccess($this->getJsonResponse());

        $entries = $this->logEntries();
        $this->assertCount(1, $entries);
        $this->assertStringContainsString('[url] => /articles', $entries[0]);
        $this->assertStringContainsString('[method] => POST', $entries[0]);
        $this->assertStringContainsString('[title] => Logged title', $entries[0]);
    }

    public function testLogsActionError(): void
    {
        $this->enableLog();
        $this->sendRequest('/articles/9999', 'GET');
        $this->assertError($this->getJsonResponse(), 404);

        $entries = $this->logEntries();
        $this->assertCount(1, $entries);
        $this->assertStringContainsString('"code": 404', $entries[0]);
        $this->assertStringContainsString('"exception": "Record not found in table `articles`.', $entries[0]);
    }

    public function testNothingLoggedWithoutExtension(): void
    {
        $this->sendRequest('/articles/1', 'GET');
        $this->assertSuccess($this->getJsonResponse());

        $this->assertSame([], $this->logEntries());
    }
}
